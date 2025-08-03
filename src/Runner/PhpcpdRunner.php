<?php

namespace Sentinel\Runner;

use SebastianBergmann\FinderFacade\FinderFacade;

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
        // Suppress deprecation warnings for PHPCPD library during execution
        $previousErrorReporting = error_reporting();
        error_reporting($previousErrorReporting & ~E_DEPRECATED);

        try {
            // Use FinderFacade to discover all PHP files in the given path, respecting exclusions.
            $finder = new FinderFacade([$path], $exclude, ['*.php']);
            /** @var array<string> $files */
            $files = $finder->findFiles();

            // Use our simple duplicate detector instead of the broken PHPCPD
            $detector = new SimpleDuplicateDetector($minLines);

            return $detector->detectDuplicates($files);
        } finally {
            // Restore original error reporting
            error_reporting($previousErrorReporting);
        }
    }
}
