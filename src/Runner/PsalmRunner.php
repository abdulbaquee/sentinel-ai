<?php

namespace Sentinel\Runner;

use Sentinel\Utils\PharAwareTrait;
use Symfony\Component\Process\Process;

class PsalmRunner extends BaseRunner
{
    use PharAwareTrait;

    public function __construct(string $projectRoot)
    {
        parent::__construct($projectRoot);
    }

    public function run(string $path, int $timeout): Process
    {
        // Convert relative paths to absolute paths first
        $absolutePath = realpath($path);
        if (!$absolutePath) {
            throw new \RuntimeException("Path not found: $path");
        }

        // Determine the target project root (where the code being analyzed is located)
        $targetProjectRoot = $this->findTargetProjectRoot($absolutePath);

        // Get command array using new robust approach with target project root
        $psalmCommand = $this->getBinaryCommandArray('psalm', $targetProjectRoot);

        // Choose config based on execution context
        if (\Phar::running()) {
            // When running from PHAR, use the extracted config if available
            $configPath = $GLOBALS['sentinel_psalm_config'] ?? null;
            if (!$configPath || !file_exists($configPath)) {
                throw new \RuntimeException("Psalm config not available in PHAR mode");
            }
        } else {
            // Regular execution - look for config in target project first, then fallback to our config
            $targetConfig = $targetProjectRoot . '/psalm.xml';
            if (file_exists($targetConfig)) {
                $configPath = $targetConfig;
            } else {
                $configPath = dirname(__DIR__, 2) . '/config/psalm.xml';
            }
        }

        $this->validateConfigFile($configPath, 'Psalm');

        // Build robust command following ChatGPT's approach
        $baseArgs = array_merge($psalmCommand, [
            '--root=' . $targetProjectRoot,    // Critical: set project root
            '--config=' . $configPath,         // Absolute config path
            '--no-cache',                      // Avoid stale cache pointing at wrong root
            '--no-diff',                       // Force full scan
            '--show-info=false',
            '--no-progress',
            $absolutePath                      // Always pass absolute target path
        ]);

        // Critical: Pass target project root as working directory to Process
        // This ensures tools can find their dependencies and configs relative to the project
        $process = $this->createProcess($baseArgs, $timeout, $targetProjectRoot);
        $process->run();

        return $process;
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
