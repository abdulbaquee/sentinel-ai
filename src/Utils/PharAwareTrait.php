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

        return dirname(__FILE__, 3); // Go up from src/Utils to PHAR root
    }

    /**
     * Resolve binary path - use PHAR's vendor if running from PHAR, otherwise use sentinel's own vendor
     */
    protected function resolveBinaryPath(string $projectRoot, string $binaryPath): string
    {
        if ($this->isRunningFromPhar()) {
            // When running from PHAR, use the PHAR's own vendor directory
            $pharDir = $this->getPharDir();
            return $pharDir . '/vendor/' . basename($binaryPath);
        }

        // When running from source, always use sentinel's own vendor directory
        // Find sentinel's root directory by looking for the sentinel binary location
        $sentinelRoot = $this->findSentinelRoot();
        return $sentinelRoot . '/' . $binaryPath;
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
            // When running from PHAR, use the PHAR's own config directory
            $pharDir = $this->getPharDir();
            return $pharDir . '/config/' . basename($configPath);
        }

        // When running from source, always use sentinel's own config directory
        $sentinelRoot = $this->findSentinelRoot();
        return $sentinelRoot . '/' . $configPath;
    }
}
