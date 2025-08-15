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
     * Resolve binary path - use PHAR's vendor if running from PHAR, otherwise use project root
     */
    protected function resolveBinaryPath(string $projectRoot, string $binaryPath): string
    {
        if ($this->isRunningFromPhar()) {
            // When running from PHAR, use the PHAR's own vendor directory
            $pharDir = $this->getPharDir();
            return $pharDir . '/vendor/' . basename($binaryPath);
        }

        // When running from source, use the project's vendor directory
        // But first check if we're running from a different directory
        $currentDir = getcwd();
        $projectRootReal = realpath($projectRoot);
        $currentDirReal = realpath($currentDir);

        // If we're not in the project directory, use the project's vendor
        if ($currentDirReal !== $projectRootReal) {
            return $projectRoot . '/' . $binaryPath;
        }

        // If we're in the project directory, use relative path
        return $binaryPath;
    }

    /**
     * Resolve configuration path - use PHAR's config if running from PHAR, otherwise use project root
     */
    protected function resolveConfigPath(string $projectRoot, string $configPath): string
    {
        if ($this->isRunningFromPhar()) {
            // When running from PHAR, use the PHAR's own config directory
            $pharDir = $this->getPharDir();
            return $pharDir . '/config/' . basename($configPath);
        }

        // When running from source, use the project's config directory
        return $projectRoot . '/' . $configPath;
    }
}
