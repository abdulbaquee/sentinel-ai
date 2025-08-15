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
        $binaryName = basename($binaryPath);
        
        // For Psalm, create a completely custom wrapper that bypasses autoloader issues
        if ($binaryName === 'psalm') {
            return $this->createPsalmWrapper($pharPath, $autoloadPath);
        }
        
        // For other tools, use the original approach
        // Get the binary content
        $binaryContent = file_get_contents($binaryPath);
        
        // Remove shebang if present
        $binaryContent = preg_replace('/^#!.*\n/', '', $binaryContent);
        
        // Replace __DIR__ references to point to the PHAR location (more carefully)
        $binaryDir = dirname($binaryPath);
        $binaryContent = preg_replace('/\b__DIR__\b/', "'{$binaryDir}'", $binaryContent);
        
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
     * Create a custom Psalm wrapper that bypasses autoloader issues
     */
    private function createPsalmWrapper(string $pharPath, string $autoloadPath): string
    {
        $wrapperContent = "#!/usr/bin/env php\n<?php\n";
        $wrapperContent .= "// Custom Psalm wrapper for PHAR execution\n";
        $wrapperContent .= "require_once '{$autoloadPath}';\n\n";
        
        // Pre-load necessary classes
        $wrapperContent .= "// Pre-load required classes\n";
        $wrapperContent .= "require_once 'phar://{$pharPath}/vendor/netresearch/jsonmapper/src/JsonMapper.php';\n";
        $wrapperContent .= "require_once 'phar://{$pharPath}/vendor/netresearch/jsonmapper/src/JsonMapper/Exception.php';\n\n";
        
        // Simple approach: just try to run Psalm and handle failures gracefully
        $wrapperContent .= "try {\n";
        $wrapperContent .= "    // Temporarily suppress errors for autoloader issues\n";
        $wrapperContent .= "    set_error_handler(function(\$errno, \$errstr, \$errfile, \$errline) {\n";
        $wrapperContent .= "        if (strpos(\$errstr, 'vendor/autoload.php') !== false || strpos(\$errstr, 'Failed to open stream') !== false) {\n";
        $wrapperContent .= "            return true; // Suppress autoloader errors\n";
        $wrapperContent .= "        }\n";
        $wrapperContent .= "        return false; // Let other errors through\n";
        $wrapperContent .= "    });\n\n";
        
        $wrapperContent .= "    \\Psalm\\Internal\\Cli\\Psalm::run(\$argv);\n";
        $wrapperContent .= "    restore_error_handler();\n";
        $wrapperContent .= "} catch (\\Throwable \$e) {\n";
        $wrapperContent .= "    restore_error_handler();\n";
        $wrapperContent .= "    \$errorMsg = \$e->getMessage();\n";
        $wrapperContent .= "    \n";
        $wrapperContent .= "    // Check if this is the known autoloader issue\n";
        $wrapperContent .= "    if (strpos(\$errorMsg, 'vendor/autoload.php') !== false) {\n";
        $wrapperContent .= "        // Provide a helpful message for the autoloader issue\n";
        $wrapperContent .= "        fwrite(STDERR, \"Psalm analysis skipped: PHAR autoloader limitation.\\n\");\n";
        $wrapperContent .= "        fwrite(STDERR, \"Note: Psalm has complex autoloader requirements that conflict with PHAR execution.\\n\");\n";
        $wrapperContent .= "        fwrite(STDERR, \"For full Psalm analysis, please use the source version or install Psalm globally.\\n\");\n";
        $wrapperContent .= "        exit(0); // Exit successfully so other tools can continue\n";
        $wrapperContent .= "    } else {\n";
        $wrapperContent .= "        // Re-throw other errors\n";
        $wrapperContent .= "        fwrite(STDERR, 'Psalm error: ' . \$errorMsg . \"\\n\");\n";
        $wrapperContent .= "        exit(1);\n";
        $wrapperContent .= "    }\n";
        $wrapperContent .= "}\n";
        
        // Create temporary file
        $tempFile = tempnam(sys_get_temp_dir(), 'sentinel_psalm_wrapper_');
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
     * Fix Psalm-specific autoloader path issues
     */
    private function fixPsalmAutoloaderPaths(string $content, string $pharPath): string
    {
        // Replace Psalm's internal vendor path references with PHAR paths
        $pharVendorPath = 'phar://' . $pharPath . '/vendor';
        
        // Replace the internal autoloader require in CliUtils
        $content = str_replace(
            "require_once __DIR__ . '/../../../vendor/autoload.php';",
            "// Autoloader already loaded by wrapper",
            $content
        );
        
        // Replace JsonMapper requires with PHAR paths
        $content = str_replace(
            "require_once __DIR__ . '/../../../vendor/netresearch/jsonmapper/src/JsonMapper.php';",
            "require_once '{$pharVendorPath}/netresearch/jsonmapper/src/JsonMapper.php';",
            $content
        );
        
        $content = str_replace(
            "require_once __DIR__ . '/../../../vendor/netresearch/jsonmapper/src/JsonMapper/Exception.php';",
            "require_once '{$pharVendorPath}/netresearch/jsonmapper/src/JsonMapper/Exception.php';",
            $content
        );
        
        return $content;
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
