<?php

namespace Sentinel\Utils;

use Symfony\Component\Console\Style\SymfonyStyle;

trait TempFileCleanupTrait
{
    /**
     * Clean up temporary directory and all its contents.
     */
    private function cleanupTempDirectory(string $tempDir, ?SymfonyStyle $io = null): void
    {
        clearstatcache(true, $tempDir);
        if (is_link($tempDir) || !is_dir($tempDir)) {
            return;
        }

        // Remove all files and subdirectories recursively
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($tempDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() || $file->isLink()) {
                $pathname = $file->getPathname();
                if (!@unlink($pathname)) {
                    if ($io !== null) {
                        $io->warning('Failed to delete temporary file: ' . $pathname);
                    }
                }
            } elseif ($file->isDir()) {
                $pathname = $file->getPathname();
                if (!@rmdir($pathname)) {
                    if ($io !== null) {
                        $io->warning('Failed to delete temporary directory: ' . $pathname);
                    }
                }
            }
        }

        // Remove the directory itself
        if (!@rmdir($tempDir)) {
            if ($io !== null) {
                $io->warning('Failed to delete temporary directory: ' . $tempDir);
            }
        }
    }

    /**
     * Create a secure temporary directory with random name.
     */
    private function createSecureTempDirectory(string $prefix = 'temp'): string
    {
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix . '-' . bin2hex(random_bytes(16));
        if (!mkdir($tempDir, 0700)) {
            throw new \RuntimeException('Unable to create temporary directory.');
        }

        return $tempDir;
    }
}
