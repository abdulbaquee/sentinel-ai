<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;

abstract class BaseRunner
{
    protected string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    /**
     * Check if a binary exists and is executable
     */
    protected function validateBinary(string $binaryPath, string $toolName): void
    {
        if (!is_file($binaryPath) || !is_executable($binaryPath)) {
            throw new RuntimeException(
                "{$toolName} binary not found or not executable at path: {$binaryPath}. "
                . 'Please ensure dependencies are installed: composer install'
            );
        }
    }

    /**
     * Check if a configuration file exists
     */
    protected function validateConfigFile(string $configPath, string $toolName): void
    {
        if (!is_file($configPath)) {
            throw new RuntimeException(
                "{$toolName} configuration file not found at path: {$configPath}. "
                . 'Please ensure the configuration file exists in the project root.'
            );
        }
    }

    /**
     * Create a Process instance with common configuration
     */
    protected function createProcess(array $args, int $timeout): Process
    {
        $process = new Process($args);
        $process->setTimeout($timeout);
        return $process;
    }

    /**
     * Determine the analysis path for project-wide analysis
     *
     * @return list<string>
     */
    protected function getAnalysisPath(string $path): array
    {
        if ($path === '.' || $path === $this->projectRoot) {
            $paths = ['src'];
            // Only include bin directory if it contains PHP files
            $phpFiles = glob($this->projectRoot . '/bin/*.php');
            if (is_dir($this->projectRoot . '/bin') && $phpFiles !== false && !empty($phpFiles)) {
                $paths[] = 'bin';
            }
            return $paths;
        }
        return [$path];
    }
}
