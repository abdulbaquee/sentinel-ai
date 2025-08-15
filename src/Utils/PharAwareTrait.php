<?php

namespace Sentinel\Utils;

/**
 * Trait for PHAR-aware path resolution
 * This helps determine if we're running from a PHAR and adjust paths accordingly
 */
trait PharAwareTrait
{
    /**
     * Check if we're running from a PHAR file
     */
    protected function isRunningFromPhar(): bool
    {
        return str_starts_with(__FILE__, 'phar://');
    }

    /**
     * Get the PHAR directory path
     */
    protected function getPharDir(): string
    {
        if (!$this->isRunningFromPhar()) {
            throw new \RuntimeException('Not running from a PHAR file');
        }

        // When running from PHAR, we need to extract the PHAR file path
        // and get its directory
        $pharFile = \Phar::running(false); // Get the PHAR file path without phar:// prefix
        return dirname($pharFile); // Get the directory containing the PHAR
    }

    /**
     * Resolve binary path - use PHAR's vendor if running from PHAR, otherwise use sentinel's own vendor
     */
    protected function resolveBinaryPath(string $projectRoot, string $binaryPath): string
    {
        if ($this->isRunningFromPhar()) {
            // When running from PHAR, binaries are inside the PHAR
            $pharPath = \Phar::running(false);
            $binaryName = basename($binaryPath);
            
            // Handle specific tools that have Composer wrapper issues
            // Call their actual binaries directly instead of wrapper scripts
            $directBinaryPath = $this->getDirectBinaryPath($pharPath, $binaryName);
            if ($directBinaryPath !== null) {
                return $directBinaryPath;
            }
            
            $internalBinaryPath = 'phar://' . $pharPath . '/vendor/bin/' . $binaryName;
            
            // Check if the binary exists inside the PHAR
            if (file_exists($internalBinaryPath)) {
                return $internalBinaryPath;
            }
            
            // If not found in PHAR, try system paths
            $systemBinary = $this->findSystemBinary($binaryName);
            
            if ($systemBinary !== null) {
                return $systemBinary;
            }
            
            // Fallback: assume tools are installed via composer global
            $homeDir = getenv('HOME') ?: getenv('USERPROFILE');
            $globalComposerBin = $homeDir . '/.composer/vendor/bin/' . $binaryName;
            if (is_file($globalComposerBin) && is_executable($globalComposerBin)) {
                return $globalComposerBin;
            }
            
            // Final fallback: suggest user to install tools
            throw new \RuntimeException(
                "Binary '{$binaryName}' not found. When using the PHAR version, please install the tools globally:\n" .
                "composer global require squizlabs/php_codesniffer vimeo/psalm phpmetrics/phpmetrics\n" .
                "Or use the source version which includes all dependencies."
            );
        }

        // When running from source, always use sentinel's own vendor directory
        $sentinelRoot = $this->findSentinelRoot();
        return $sentinelRoot . '/' . $binaryPath;
    }

    /**
     * Build process arguments for a binary, handling PHAR binaries properly
     */
    protected function buildProcessArgs(string $binaryPath, array $additionalArgs = []): array
    {
        if (str_starts_with($binaryPath, 'phar://')) {
            // For PHAR binaries, we need to handle them specially
            $binaryName = basename($binaryPath);
            
            // For tools with Composer wrapper issues, extract and run via temporary file
            if (in_array($binaryName, ['psalm', 'phpmetrics'])) {
                $tempBinary = $this->extractBinaryToTemp($binaryPath);
                return array_merge(['php', $tempBinary], $additionalArgs);
            }
            
            // For other PHAR binaries, run them through PHP
            return array_merge(['php', $binaryPath], $additionalArgs);
        }
        
        // For regular binaries, use them directly
        return array_merge([$binaryPath], $additionalArgs);
    }

    /**
     * Extract a PHAR binary to a temporary file for execution
     */
    private function extractBinaryToTemp(string $binaryPath): string
    {
        $pharPath = \Phar::running(false);
        $autoloadPath = 'phar://' . $pharPath . '/vendor/autoload.php';
        
        // Get the binary content
        $binaryContent = file_get_contents($binaryPath);
        
        // Remove shebang if present
        $binaryContent = preg_replace('/^#!.*\n/', '', $binaryContent);
        
        // Replace __DIR__ references to point to the PHAR location
        $binaryDir = dirname($binaryPath);
        $binaryContent = str_replace('__DIR__', "'{$binaryDir}'", $binaryContent);
        
        // Find and replace the require_once line or add autoloader after <?php
        if (preg_match('/^(<\?php\s*\n)(namespace .*?;.*?\n)(.*)$/s', $binaryContent, $matches)) {
            // Pattern: <?php namespace...; ... rest
            $phpTag = $matches[1];
            $namespace = $matches[2];
            $rest = $matches[3];
            
            $wrapperContent = "#!/usr/bin/env php\n";
            $wrapperContent .= $phpTag;
            $wrapperContent .= $namespace;
            $wrapperContent .= "require_once '{$autoloadPath}';\n";
            $wrapperContent .= $rest;
        } else {
            // Fallback: add after <?php
            $wrapperContent = "#!/usr/bin/env php\n";
            $wrapperContent .= preg_replace('/^<\?php\s*\n/', "<?php\nrequire_once '{$autoloadPath}';\n", $binaryContent);
        }
        
        // Create temporary file
        $tempFile = tempnam(sys_get_temp_dir(), 'sentinel_' . basename($binaryPath) . '_');
        file_put_contents($tempFile, $wrapperContent);
        chmod($tempFile, 0755);
        
        // Register cleanup
        register_shutdown_function(function() use ($tempFile) {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        });
        
        return $tempFile;
    }

    /**
     * Extract a config file from PHAR to temporary location if needed
     */
    protected function extractConfigIfNeeded(string $configPath): string
    {
        if (str_starts_with($configPath, 'phar://')) {
            $configContent = file_get_contents($configPath);
            $tempConfigFile = tempnam(sys_get_temp_dir(), 'sentinel_config_');
            file_put_contents($tempConfigFile, $configContent);
            
            // Register cleanup
            register_shutdown_function(function() use ($tempConfigFile) {
                if (file_exists($tempConfigFile)) {
                    unlink($tempConfigFile);
                }
            });
            
            return $tempConfigFile;
        }
        
        return $configPath;
    }

    /**
     * Get direct binary path for tools that have Composer wrapper issues
     */
    private function getDirectBinaryPath(string $pharPath, string $binaryName): ?string
    {
        $directPaths = [
            'psalm' => 'phar://' . $pharPath . '/vendor/vimeo/psalm/psalm',
            'phpmetrics' => 'phar://' . $pharPath . '/vendor/phpmetrics/phpmetrics/bin/phpmetrics',
        ];
        
        if (isset($directPaths[$binaryName])) {
            $directPath = $directPaths[$binaryName];
            if (file_exists($directPath)) {
                return $directPath;
            }
        }
        
        return null;
    }

    /**
     * Find a binary in the system PATH
     */
    private function findSystemBinary(string $binaryName): ?string
    {
        // Try to find the binary using 'which' command
        $process = proc_open(
            "which $binaryName",
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        
        if (is_resource($process)) {
            $output = stream_get_contents($pipes[1]);
            $exitCode = proc_close($process);
            
            if ($exitCode === 0 && !empty(trim($output))) {
                $path = trim($output);
                if (is_file($path) && is_executable($path)) {
                    return $path;
                }
            }
        }
        
        return null;
    }

    /**
     * Find sentinel's root directory by tracing back from this file
     */
    protected function findSentinelRoot(): string
    {
        // This file is in src/Utils/, so go up 2 levels to get sentinel root
        return dirname(__DIR__, 2);
    }

    /**
     * Resolve configuration path - use PHAR's config if running from PHAR, otherwise use sentinel's own config
     */
    protected function resolveConfigPath(string $projectRoot, string $configPath): string
    {
        if ($this->isRunningFromPhar()) {
            // When running from PHAR, config files are inside the PHAR
            return 'phar://' . \Phar::running(false) . '/config/' . basename($configPath);
        }

        // When running from source, always use sentinel's own config directory
        $sentinelRoot = $this->findSentinelRoot();
        return $sentinelRoot . '/' . $configPath;
    }
}
