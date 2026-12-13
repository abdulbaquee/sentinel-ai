<?php

namespace Sentinel\Command;

use Sentinel\Utils\FileCacheManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'cache',
    description: 'Manage WebGrapple Sentinel cache for incremental analysis.',
)]
class CacheCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('clear', 'c', InputOption::VALUE_NONE, 'Clear all cache')
            ->addOption(
                'clear-tool',
                null,
                InputOption::VALUE_REQUIRED,
                'Clear cache for specific tool (phpcs, phpstan, phpmetrics, phpcpd)'
            )
            ->addOption('stats', 's', InputOption::VALUE_NONE, 'Show cache statistics')
            ->addOption('status', null, InputOption::VALUE_NONE, 'Show cache status')
            ->addOption('path', 'p', InputOption::VALUE_REQUIRED, 'Path to analyze for cache status', 'src');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $cacheManager = new FileCacheManager($this->projectRoot);

        $io->title('WebGrapple Sentinel Cache Management');

        // Check if cache is enabled
        if (!$cacheManager->isCacheEnabled()) {
            $io->error('Cache is not enabled. Cache directory is not writable.');
            return self::FAILURE;
        }

        // Handle clear cache
        if ($input->getOption('clear')) {
            $cacheManager->clearCache();
            $io->success('All cache cleared successfully.');
            return self::SUCCESS;
        }

        // Handle clear specific tool cache
        $clearTool = $input->getOption('clear-tool');
        if ($clearTool !== null) {
            $validTools = ['phpcs', 'phpstan', 'phpmetrics', 'phpcpd'];
            if (!in_array($clearTool, $validTools)) {
                $io->error("Invalid tool. Valid tools are: " . implode(', ', $validTools));
                return self::FAILURE;
            }

            /** @var string $clearTool */
            $cacheManager->clearCache($clearTool);
            $io->success("Cache cleared for tool: {$clearTool}");
            return self::SUCCESS;
        }

        // Handle show stats
        if ($input->getOption('stats')) {
            $this->displayCacheStats($io, $cacheManager);
            return self::SUCCESS;
        }

        // Handle show status
        if ($input->getOption('status')) {
            /** @var string $path */
            $path = $input->getOption('path');
            $this->displayCacheStatus($io, $cacheManager, $path);
            return self::SUCCESS;
        }

        // Default: show help
        $io->text('Use one of the following options:');
        $io->listing([
            '--clear: Clear all cache',
            '--clear-tool <tool>: Clear cache for specific tool',
            '--stats: Show cache statistics',
            '--status: Show cache status for a path'
        ]);

        return self::SUCCESS;
    }

    private function displayCacheStats(SymfonyStyle $io, FileCacheManager $cacheManager): void
    {
        $stats = $cacheManager->getCacheStats();

        $io->section('Cache Statistics');

        $io->table(
            ['Metric', 'Value'],
            [
                ['Cache Directory', $stats['cache_directory']],
                ['Total Cache Files', $stats['total_cache_files']],
                ['Total Cache Size', $this->formatBytes((int) $stats['total_cache_size'])],
            ]
        );
    }

    private function displayCacheStatus(SymfonyStyle $io, FileCacheManager $cacheManager, string $path): void
    {
        $io->section("Cache Status for: {$path}");

        $tools = ['phpcs', 'phpstan', 'phpmetrics', 'phpcpd'];
        $statusRows = [];

        foreach ($tools as $tool) {
            $isValid = $cacheManager->isCacheValid($tool, $path, null);
            $cachedResults = $cacheManager->getCachedResults($tool, $path, null);

            $status = $isValid ? '<info>Valid</info>' : '<error>Invalid/Expired</error>';
            $hasResults = $cachedResults !== null ? 'Yes' : 'No';

            $statusRows[] = [$tool, $status, $hasResults];
        }

        $io->table(['Tool', 'Cache Status', 'Has Results'], $statusRows);

        // Show changed files
        $changedFiles = $cacheManager->getChangedFiles($path);
        if (!empty($changedFiles)) {
            $io->section('Changed Files (require re-analysis)');
            $io->listing($changedFiles);
        } else {
            $io->success('No changed files detected. Cache is up to date.');
        }
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= (1 << (10 * $pow));

        /** @var int $pow */
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}
