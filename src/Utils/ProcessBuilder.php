<?php

namespace Sentinel\Utils;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Builder class for creating common process patterns
 * This helps reduce code duplication in runner classes
 */
class ProcessBuilder
{
    /**
     * Build a process with common configuration
     */
    public static function buildProcess(array $args, int $timeout, ?string $workingDirectory = null): Process
    {
        $process = new Process($args);
        $process->setTimeout($timeout);

        if ($workingDirectory !== null) {
            $process->setWorkingDirectory($workingDirectory);
        }

        return $process;
    }

    /**
     * Validate binary exists and is executable
     */
    public static function validateBinary(string $binaryPath, string $toolName): void
    {
        // Check if we're dealing with a PHAR binary
        if (str_starts_with($binaryPath, 'phar://')) {
            // For PHAR binaries, just check if the file exists
            if (!is_file($binaryPath)) {
                throw new RuntimeException(
                    "{$toolName} binary not found at path: {$binaryPath}. "
                    . 'Please ensure dependencies are installed: composer install'
                );
            }
            return;
        }
        
        // For regular files, check both existence and executability
        if (!is_file($binaryPath) || !is_executable($binaryPath)) {
            throw new RuntimeException(
                "{$toolName} binary not found or not executable at path: {$binaryPath}. "
                . 'Please ensure dependencies are installed: composer install'
            );
        }
    }

    /**
     * Validate configuration file exists
     */
    public static function validateConfigFile(string $configPath, string $toolName): void
    {
        if (!is_file($configPath)) {
            throw new RuntimeException(
                "{$toolName} configuration file not found at path: {$configPath}. "
                . 'Please ensure the configuration file exists in the project root.'
            );
        }
    }
}
