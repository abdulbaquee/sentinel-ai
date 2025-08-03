<?php

namespace Sentinel\Command;

use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

abstract class BaseCommand extends Command
{
    protected string $projectRoot;

    public function __construct()
    {
        parent::__construct();
        $this->projectRoot = $this->findProjectRoot();
    }

    /**
     * Configure common options shared between commands
     */
    protected function configureCommonOptions(): void
    {
        $this
            ->addArgument('path', InputArgument::REQUIRED, 'The path to the directory or file to process.')
            ->addOption('timeout', 't', InputOption::VALUE_REQUIRED, 'The timeout for the process in seconds.', 300)
            ->addOption('standard', 's', InputOption::VALUE_REQUIRED, 'The PHPCS coding standard to use.', 'PSR12')
            ->addOption(
                'ignore',
                'i',
                InputOption::VALUE_REQUIRED,
                'Comma-separated list of patterns to ignore.',
                null
            );
    }

    /**
     * Validate and get the real path from input
     */
    protected function validatePath(InputInterface $input, SymfonyStyle $io): string|false
    {
        /** @var string $path */
        $path = $input->getArgument('path');
        $realpath = realpath($path);

        if ($realpath === false) {
            $io->error("The specified path does not exist: " . $path);
            return false;
        }

        return $realpath;
    }

    /**
     * Get common options from input
     */
    protected function getCommonOptions(InputInterface $input): array
    {
        /** @var string $standard */
        $standard = $input->getOption('standard');
        /** @var string|null $ignore */
        $ignore = $input->getOption('ignore');
        $timeout = (int) $input->getOption('timeout');

        return [
            'standard' => $standard,
            'ignore' => $ignore,
            'timeout' => $timeout,
        ];
    }

    /**
     * Display common configuration information
     */
    protected function displayConfiguration(SymfonyStyle $io, string $realpath, array $options, string $mode = ''): void
    {
        $io->comment('Configuration:');
        /** @var string $standard */
        $standard = $options['standard'];
        $io->text('  Standard: ' . $standard);
        $io->text('  Path: ' . $realpath);
        if ($options['ignore'] !== null) {
            /** @var string $ignore */
            $ignore = $options['ignore'];
            $io->text('  Ignore: ' . $ignore);
        }
        /** @var int $timeout */
        $timeout = $options['timeout'];
        $io->text('  Timeout: ' . $timeout . ' seconds');
        if ($mode !== '') {
            $io->text('  Mode: ' . $mode);
        }
    }

    /**
     * Find the project root directory by looking for composer.json
     */
    protected function findProjectRoot(): string
    {
        $currentDir = getcwd();
        if ($currentDir === false) {
            throw new RuntimeException('Unable to determine the current working directory.');
        }

        // Look for composer.json to find project root
        $dir = $currentDir;
        while ($dir !== dirname($dir)) {
            if (is_file($dir . '/composer.json')) {
                return $dir;
            }
            $dir = dirname($dir);
        }

        // Fallback to current directory
        return $currentDir;
    }

    /**
     * Extract the first JSON object from a string output
     */
    protected function extractFirstJsonObject(string $output): string
    {
        // Find the first occurrence of a JSON object
        $start = strpos($output, '{');
        if ($start === false) {
            return '';
        }

        // Find the matching closing brace
        $braceCount = 0;
        $end = $start;
        for ($i = $start; $i < strlen($output); $i++) {
            $char = $output[$i];
            if ($char === '{') {
                $braceCount++;
            } elseif ($char === '}') {
                $braceCount--;
                if ($braceCount === 0) {
                    $end = $i;
                    break;
                }
            }
        }

        return substr($output, $start, $end - $start + 1);
    }

    /**
     * Display error output in a formatted way
     */
    protected function displayErrorOutput(SymfonyStyle $io, string $errorOutput): void
    {
        if (!empty(trim($errorOutput))) {
            $io->text('Error output:');
            $io->text($errorOutput);
        }
    }
}
