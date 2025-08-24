<?php

namespace Sentinel\Runner;

class PhpcpdRunner
{
    /**
     * @param string $path The directory path to analyze.
     * @param list<string> $exclude Patterns to exclude from analysis.
     * @param int $minLines Minimum number of identical lines to consider a clone.
     * @return array<array-key, array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int}>
     */
    public function run(string $path, array $exclude, int $minLines = 5): array
    {
        // Discover all PHP files in the given path, respecting exclusions
        $files = $this->findPhpFiles($path, $exclude);

        // Use our simple duplicate detector
        $detector = new SimpleDuplicateDetector($minLines);

        return $detector->detectDuplicates($files);
    }

    /**
     * Run PHPCpd analysis with a specific list of files (more efficient)
     *
     * @param list<string> $filePaths List of PHP file paths to analyze
     * @param int $minLines Minimum number of identical lines to consider a clone
     * @return array<array-key, array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int}>
     */
    public function runWithFileList(array $filePaths, int $minLines = 5): array
    {
        // Filter to ensure only PHP files are included
        $phpFiles = array_filter($filePaths, function ($path) {
            return is_file($path) && pathinfo($path, PATHINFO_EXTENSION) === 'php';
        });

        if (empty($phpFiles)) {
            return [];
        }

        // Use our simple duplicate detector
        $detector = new SimpleDuplicateDetector($minLines);

        return $detector->detectDuplicates($phpFiles);
    }

    /**
     * Find all PHP files in the given path, excluding specified patterns
     *
     * @param string $path The directory or file path to search
     * @param list<string> $exclude Patterns to exclude
     * @return list<string>
     */
    private function findPhpFiles(string $path, array $exclude): array
    {
        $files = [];

        // If path is a file, check if it's a PHP file and not excluded
        if (is_file($path)) {
            if (pathinfo($path, PATHINFO_EXTENSION) === 'php') {
                // Check if file should be excluded
                $shouldExclude = false;
                foreach ($exclude as $pattern) {
                    if (str_contains($path, $pattern)) {
                        $shouldExclude = true;
                        break;
                    }
                }

                if (!$shouldExclude) {
                    $files[] = $path;
                }
            }
            return $files;
        }

        // If path is a directory, scan recursively
        if (is_dir($path)) {
            $directoryIterator = new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS);
            $iterator = new \RecursiveIteratorIterator($directoryIterator);

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $filePath = $file->getPathname();

                    // Check if file should be excluded
                    $shouldExclude = false;
                    foreach ($exclude as $pattern) {
                        if (str_contains($filePath, $pattern)) {
                            $shouldExclude = true;
                            break;
                        }
                    }

                    if (!$shouldExclude) {
                        $files[] = $filePath;
                    }
                }
            }
        }

        return $files;
    }
}
