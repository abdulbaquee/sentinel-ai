<?php

declare(strict_types=1);

namespace Sentinel\Runner;

use Sentinel\Support\ToolExecutor;
use Symfony\Component\Process\Process;

class PhpcsRunner extends BaseRunner
{
    private ToolExecutor $toolExecutor;

    public function __construct(string $projectRoot)
    {
        parent::__construct($projectRoot);
        $this->toolExecutor = new ToolExecutor();
    }

    public function run(string $path, string $standard, ?string $ignore, int $timeout): Process
    {
        // Convert relative paths to absolute paths first
        $absolutePath = realpath($path);
        if (!$absolutePath) {
            throw new \RuntimeException("Path not found: $path");
        }

        // Determine the target project root (where the code being analyzed is located)
        $targetProjectRoot = $this->findTargetProjectRoot($absolutePath);

        // Get executable path using ToolExecutor
        $phpcsPath = $this->toolExecutor->getExecutablePath('phpcs');
        
        // Ensure we have an absolute path for PHPCS
        if (!is_file($phpcsPath)) {
            $phpcsPath = realpath($this->projectRoot . '/' . $phpcsPath);
        } else {
            $phpcsPath = realpath($phpcsPath);
        }
        
        $phpcsCommand = [PHP_BINARY, $phpcsPath];

        // Build robust command following ChatGPT's approach
        $baseArgs = array_merge($phpcsCommand, [
            '--standard=' . $standard,
            '--report=json',
            '--no-colors',
            '--no-cache',                      // Disable PHPCS cache to avoid issues
            $absolutePath                      // Always pass absolute target path
        ]);

        // Enhanced ignore pattern handling
        $ignorePatterns = $this->buildIgnorePatterns($ignore, $targetProjectRoot);
        if (!empty($ignorePatterns)) {
            $baseArgs[] = '--ignore=' . $ignorePatterns;
        }

        // Critical: Pass target project root as working directory to Process
        // This ensures PHPCS can find coding standards and configs relative to the project
        $process = $this->createProcess($baseArgs, $timeout, $targetProjectRoot);
        $process->run();

        return $process;
    }

    /**
     * Build comprehensive ignore patterns to exclude vendor and other large directories
     */
    private function buildIgnorePatterns(?string $userIgnore, string $projectRoot): string
    {
        $defaultPatterns = [
            'vendor/*',
            'var/*',
            'node_modules/*',
            '.git/*',
            'storage/*',
            'cache/*',
            'tmp/*',
            'temp/*',
            'build/*',
            'dist/*',
            'coverage/*',
            '.phpunit.cache/*'
        ];

        $patterns = $defaultPatterns;

        // Add user-specified ignore patterns
        if ($userIgnore !== null && $userIgnore !== '') {
            $userPatterns = array_map('trim', explode(',', $userIgnore));
            $patterns = array_merge($patterns, $userPatterns);
        }

        // Remove duplicates and empty patterns
        $patterns = array_filter(array_unique($patterns));

        return implode(',', $patterns);
    }

    /**
     * Find the project root of the target being analyzed
     */
    private function findTargetProjectRoot(string $path): string
    {
        // If it's a file, use its directory
        if (is_file($path)) {
            $dir = dirname($path);
        } else {
            $dir = $path;
        }

        // Look for composer.json to find the actual project root
        while ($dir !== dirname($dir)) {
            if (is_file($dir . '/composer.json')) {
                return $dir;
            }
            $dir = dirname($dir);
        }

        // Fallback to the directory containing the path
        return is_file($path) ? dirname($path) : $path;
    }
}
