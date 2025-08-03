<?php

namespace Sentinel\Runner;

/**
 * Simple duplicate code detector to replace the abandoned PHPCPD library
 */
class SimpleDuplicateDetector
{
    private int $minLines;

    private const int BOILERPLATE_PATTERN_THRESHOLD = 2;
    private const int MIN_NON_BOILERPLATE_LENGTH = 30;

    public function __construct(int $minLines = 5)
    {
        $this->minLines = $minLines;
    }

    /**
     * @param array<string> $files
     * @return array<array-key, array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int}>
     */
    public function detectDuplicates(array $files): array
    {
        $duplicates = [];
        $fileContents = [];

        // Read all file contents
        foreach ($files as $file) {
            if (is_file($file)) {
                $content = file_get_contents($file);
                if ($content !== false) {
                    $fileContents[$file] = $content;
                }
            }
        }

        // Compare files for duplicates (avoiding same file comparisons)
        $fileList = array_keys($fileContents);
        for ($i = 0; $i < count($fileList); $i++) {
            for ($j = $i + 1; $j < count($fileList); $j++) {
                $file1 = $fileList[$i];
                $file2 = $fileList[$j];

                $fileDuplicates = $this->findDuplicatesBetweenFiles(
                    $fileContents[$file1],
                    $fileContents[$file2],
                    $file1,
                    $file2
                );

                $duplicates = array_merge($duplicates, $fileDuplicates);
            }
        }

        return $duplicates;
    }

    /**
     * @return array<array-key, array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int}>
     */
    private function findDuplicatesBetweenFiles(string $content1, string $content2, string $file1, string $file2): array
    {
        $duplicates = [];
        $lines1 = explode("\n", $content1);
        $lines2 = explode("\n", $content2);
        $window = $this->minLines;

        // Build hashes for all windows in file1
        $hashes1 = [];
        for ($i = 0; $i <= count($lines1) - $window; $i++) {
            $hash = $this->hashLinesWindow($lines1, $i, $window);
            $hashes1[$hash][] = $i;
        }

        // Scan file2 for matching windows
        $used1 = [];
        $used2 = [];
        for ($j = 0; $j <= count($lines2) - $window; $j++) {
            $hash = $this->hashLinesWindow($lines2, $j, $window);
            if (isset($hashes1[$hash])) {
                foreach ($hashes1[$hash] as $i) {
                    // Check if this region was already matched
                    if (isset($used1[$i]) || isset($used2[$j])) {
                        continue;
                    }
                    // Verify actual lines to avoid hash collision
                    $matchLength = $this->findMatchLength($lines1, $lines2, $i, $j);
                    if ($matchLength >= $window && $this->isSignificantDuplicate($lines1, $i, $matchLength)) {
                        $duplicates[] = [
                            'file1' => $file1,
                            'file2' => $file2,
                            'lines' => $matchLength,
                            'startLine1' => $i + 1,
                            'startLine2' => $j + 1
                        ];
                        // Mark these regions as used to avoid overlapping matches
                        for ($k = 0; $k < $matchLength; $k++) {
                            $used1[$i + $k] = true;
                            $used2[$j + $k] = true;
                        }
                        // Move j forward to skip overlapping
                        $j += $matchLength - 1;
                        break;
                    }
                }
            }
        }

        return $duplicates;
    }

    private function findMatchLength(array $lines1, array $lines2, int $start1, int $start2): int
    {
        $length = 0;
        $maxLength = min(count($lines1) - $start1, count($lines2) - $start2);

        for ($i = 0; $i < $maxLength; $i++) {
            /** @var string $line1 */
            $line1 = $lines1[$start1 + $i];
            /** @var string $line2 */
            $line2 = $lines2[$start2 + $i];
            if (trim($line1) === trim($line2)) {
                $length++;
            } else {
                break;
            }
        }

        return $length;
    }

    /**
     * Check if the duplicate is significant (not just common boilerplate)
     */
    private function isSignificantDuplicate(array $lines, int $startLine, int $length): bool
    {
        // Get the duplicate content
        $duplicateContent = '';
        for ($i = 0; $i < $length; $i++) {
            /** @var string $line */
            $line = $lines[$startLine + $i];
            $duplicateContent .= trim($line) . "\n";
        }

        // Filter out common boilerplate patterns
        $commonPatterns = [
            'namespace Sentinel\\Runner;',
            'use Symfony\\Component\\Process\\Process;',
            'use RuntimeException;',
            'class ',
            'public function __construct',
            'private string $projectRoot;',
            'protected string $projectRoot;',
            'public function run(',
            'return Command::SUCCESS;',
            'return Command::FAILURE;',
            'extends BaseRunner',
            'use Sentinel\\Utils\\TempFileCleanupTrait;',
            'use Sentinel\\Runner\\BaseRunner;',
            'abstract class BaseRunner',
            'protected function validateBinary',
            'protected function validateConfigFile',
            'protected function createProcess',
            'protected function getAnalysisPath'
        ];

        // Count how many boilerplate patterns are present
        // Build a single regex pattern to match any boilerplate pattern
        $escapedPatterns = array_map(function($p) { return preg_quote($p, '/'); }, $commonPatterns);
        $regex = '/(' . implode('|', $escapedPatterns) . ')/';
        if (preg_match_all($regex, $duplicateContent, $matches)) {
            $boilerplateCount = count($matches[0]);
        } else {
            $boilerplateCount = 0;
        }

        // If more than the threshold boilerplate patterns are present, it's likely just common code
        if ($boilerplateCount >= self::BOILERPLATE_PATTERN_THRESHOLD) {
            return false;
        }

        // Check if the content is mostly boilerplate
        // Remove lines that are boilerplate patterns
        $lines = explode("\n", $duplicateContent);
        $filteredLines = [];
        foreach ($lines as $line) {
            $isBoilerplate = false;
            foreach ($commonPatterns as $pattern) {
                // Remove lines that start with or exactly match the pattern (trimmed)
                if (trim($line) === $pattern || str_starts_with(trim($line), $pattern)) {
                    $isBoilerplate = true;
                    break;
                }
            }
            if (!$isBoilerplate && trim($line) !== '') {
                $filteredLines[] = $line;
            }
        }
        $linesWithoutBoilerplate = trim(implode("\n", $filteredLines));

        // If removing boilerplate leaves very little content, it's likely just boilerplate
        if (strlen($linesWithoutBoilerplate) < self::MIN_NON_BOILERPLATE_LENGTH) {
            return false;
        }

        return true;
    }
}
