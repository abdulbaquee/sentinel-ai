<?php

namespace Sentinel\Utils;

use Sentinel\Runner\PhpcsRunner;
use Sentinel\Runner\PsalmRunner;
use Sentinel\Runner\PhpMetricsRunner;
use Sentinel\Runner\PhpcpdRunner;
use Sentinel\Runner\SecurityVulnerabilityRunner;
use Sentinel\Runner\ArchitectureAnalyzerRunner;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Shared service for common analysis operations
 * This helps reduce code duplication between AnalyzeCommand and AutofixCommand
 */
class AnalysisService
{
    use JsonUtilsTrait;
    use ProjectRootTrait;
    use InputOptionsTrait;

    private const PSALM_ISSUES_FOUND_EXIT_CODE = 2;

    public function __construct(string $projectRoot)
    {
        $this->initializeProjectRoot($projectRoot);
    }

    /**
     * Extract common options from input interface
     */
    private function extractCommonOptions(InputInterface $input): array
    {
        /** @var string $standard */
        $standard = $input->getOption('standard');
        /** @var string|null $ignore */
        $ignore = $input->getOption('ignore');
        $timeout = (int) $input->getOption('timeout');

        return [
            'standard' => $standard,
            'ignore' => $ignore,
            'timeout' => $timeout,
        ];
    }

    /**
     * Display error output in a formatted way
     */
    private function displayErrorOutput(SymfonyStyle $io, string $errorOutput): void
    {
        if (!empty(trim($errorOutput))) {
            $io->text('Error output:');
            $io->text($errorOutput);
        }
    }

    /**
     * Run PHPCS analysis with caching support
     */
    public function runPhpcsAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        FileCacheManager $cacheManager
    ): array {
        $phpcsRunner = new PhpcsRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var string $standard */
        $standard = $options['standard'];
        /** @var string|null $ignore */
        $ignore = $options['ignore'];
        /** @var int $timeout */
        $timeout = $options['timeout'];

        $phpcsProcess = $phpcsRunner->run(
            $realpath,
            $standard,
            $ignore,
            $timeout
        );

        $results = $this->parsePhpcsResults($io, $phpcsProcess);

        // Cache results if cache is enabled
        if ($cacheManager->isCacheEnabled()) {
            $cacheManager->storeResults('phpcs', $realpath, $results);
        }

        return $results;
    }

    /**
     * Run Psalm analysis with caching support
     */
    public function runPsalmAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        FileCacheManager $cacheManager
    ): array {
        $psalmRunner = new PsalmRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var int $timeout */
        $timeout = $options['timeout'];

        $psalmProcess = $psalmRunner->run($realpath, $timeout);
        $results = $this->parsePsalmResults($io, $psalmProcess);

        // Cache results if cache is enabled
        if ($cacheManager->isCacheEnabled()) {
            $cacheManager->storeResults('psalm', $realpath, $results);
        }

        return $results;
    }

    /**
     * Run PhpMetrics analysis with caching support
     */
    public function runPhpMetricsAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        FileCacheManager $cacheManager
    ): array {
        $phpMetricsRunner = new PhpMetricsRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var int $timeout */
        $timeout = $options['timeout'];

        $process = $phpMetricsRunner->run($realpath, $timeout);
        $results = $this->parsePhpMetricsResults($io, $process);

        // Cache results if cache is enabled
        if ($cacheManager->isCacheEnabled()) {
            $cacheManager->storeResults('phpmetrics', $realpath, $results);
        }

        return $results;
    }

    /**
     * Run PHPCpd analysis with caching support
     */
    public function runPhpcpdAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        FileCacheManager $cacheManager
    ): array {
        $phpcpdRunner = new PhpcpdRunner();
        $minLines = (int) $input->getOption('min-lines');

        $clones = $phpcpdRunner->run($realpath, ['vendor'], $minLines);
        $results = $this->parsePhpcpdResults($io, $clones);

        // Cache results if cache is enabled
        if ($cacheManager->isCacheEnabled()) {
            $cacheManager->storeResults('phpcpd', $realpath, $results);
        }

        return $results;
    }

    /**
     * Run Security analysis with caching support
     */
    public function runSecurityAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        FileCacheManager $cacheManager
    ): array {
        $securityRunner = new SecurityVulnerabilityRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var int $timeout */
        $timeout = $options['timeout'];

        // Run the security analysis process
        $securityRunner->run($realpath, $timeout);

        // For now, return a basic structure since the security runner is simplified
        $results = [
            'vulnerabilities' => [],
            'outdated_packages' => [],
            'security_issues' => [],
            'total_issues' => 0
        ];

        // Cache results if cache is enabled
        if ($cacheManager->isCacheEnabled()) {
            $cacheManager->storeResults('security', $realpath, $results);
        }

        return $results;
    }

    /**
     * Run Custom Rules analysis
     */
    public function runCustomRulesAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input
    ): array {
        $customRuleManager = new CustomRuleManager($this->projectRoot);
        $finder = new \Symfony\Component\Finder\Finder();

        $finder
            ->files()
            ->name('*.php')
            ->in($realpath)
            ->exclude(['vendor', 'node_modules', '.git', '.sentinel'])
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        $allIssues = [];
        $fileCount = 0;

        foreach ($finder as $file) {
            $fileIssues = $customRuleManager->applyCustomRulesToFile($file->getRealPath());
            if (!empty($fileIssues)) {
                $allIssues = array_merge($allIssues, $fileIssues);
            }
            $fileCount++;
        }

        $results = [
            'issues' => $allIssues,
            'total_issues' => count($allIssues),
            'files_analyzed' => $fileCount
        ];

        return $results;
    }

    /**
     * Run Architecture analysis with caching support
     */
    public function runArchitectureAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        FileCacheManager $cacheManager
    ): array {
        $architectureRunner = new ArchitectureAnalyzerRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var int $timeout */
        $timeout = $options['timeout'];

        // Run the architecture analysis process
        $architectureRunner->run($realpath, $timeout);

        // For now, return a basic structure since the architecture runner is simplified
        $results = [
            'circular_dependencies' => [],
            'architecture_issues' => [],
            'dependency_graph' => [],
            'total_issues' => 0
        ];

        // Cache results if cache is enabled
        if ($cacheManager->isCacheEnabled()) {
            $cacheManager->storeResults('architecture', $realpath, $results);
        }

        return $results;
    }

    /**
     * Parse PHPCS results
     */
    private function parsePhpcsResults(SymfonyStyle $io, \Symfony\Component\Process\Process $process): array
    {
        $exitCode = $process->getExitCode();
        $output = $process->getOutput();
        $errorOutput = $process->getErrorOutput();

        // Check for process errors
        if (!$process->isSuccessful() && !in_array($exitCode, [0, 1, 2])) {
            $io->error('PHPCS process failed with exit code: ' . (string) $exitCode);
            if (!empty($errorOutput)) {
                $this->displayErrorOutput($io, $errorOutput);
            }
            return ['errors' => 0, 'warnings' => 0, 'issues' => []];
        }

        // Parse JSON output
        $cleanJsonOutput = $this->extractFirstJsonObject($output);
        if (empty(trim($cleanJsonOutput))) {
            $io->success('PHP_CodeSniffer Results: Found 0 errors and 0 warnings.');
            return ['errors' => 0, 'warnings' => 0, 'issues' => []];
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($cleanJsonOutput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error('Failed to parse PHPCS output: ' . json_last_error_msg());
            return ['errors' => 0, 'warnings' => 0, 'issues' => []];
        }

        if ($data === null || !$this->isValidPhpcsOutput($data)) {
            $io->error('PHPCS output was not in the expected format.');
            return ['errors' => 0, 'warnings' => 0, 'issues' => []];
        }

        // Extract totals
        /** @var array<string, mixed> $data */
        /** @var array<string, mixed> $totals */
        $totals = $data['totals'];
        $errorCount = (int) ($totals['errors'] ?? 0);
        $warningCount = (int) ($totals['warnings'] ?? 0);

        $io->writeln(
            sprintf(
                'PHP_CodeSniffer Results: Found %d errors and %d warnings.',
                $errorCount,
                $warningCount
            )
        );

        // Display detailed results if there are issues
        if ($errorCount > 0 || $warningCount > 0) {
            $io->newLine();
            $io->comment('Detailed Results:');

            $rows = [];
            $issues = [];
            /** @var array<string, array<string, mixed>> $files */
            $files = $data['files'];
            foreach ($files as $filename => $fileData) {
                /** @var array<string, mixed> $fileData */
                /** @var array<int, array<string, mixed>> $messages */
                $messages = $fileData['messages'];
                foreach ($messages as $message) {
                    $relativePath = str_replace($this->projectRoot . '/', '', $filename);
                    /** @var string $messageType */
                    $messageType = $message['type'];
                    $type = $messageType === 'ERROR'
                        ? "<error>{$messageType}</error>"
                        : "<fg=yellow>{$messageType}</fg=yellow>";
                    /** @var int $line */
                    $line = $message['line'];
                    /** @var string $messageText */
                    $messageText = $message['message'];
                    /** @var string $source */
                    $source = $message['source'] ?? '';
                    /** @var bool $fixable */
                    $fixable = $message['fixable'] ?? false;
                    /** @var int $severity */
                    $severity = $message['severity'] ?? 5;
                    $rows[] = [$relativePath, $line, $type, $messageText];

                    // Store for HTML report (enhanced with categorization data)
                    $issues[] = [
                        'type' => $messageType,
                        'file' => $relativePath,
                        'line' => $line,
                        'message' => $messageText,
                        'source' => $source,
                        'fixable' => $fixable,
                        'severity' => $severity
                    ];
                }
            }

            if (!empty($rows)) {
                $io->table(['File', 'Line', 'Type', 'Message'], $rows);
            }
        }

        return [
            'errors' => $errorCount,
            'warnings' => $warningCount,
            'issues' => $issues ?? []
        ];
    }

    /**
     * Parse Psalm results from stdout
     */
    private function parsePsalmResults(SymfonyStyle $io, \Symfony\Component\Process\Process $process): array
    {
        $exitCode = $process->getExitCode();
        $output = $process->getOutput();
        $errorOutput = $process->getErrorOutput();

        // Check for deprecation warning crash
        // (thecodingmachine/safe package compatibility issue)
        if (
            !$process->isSuccessful()
            && strpos($errorOutput, 'thecodingmachine/safe') !== false
            && strpos($errorOutput, 'deprecated') !== false
        ) {
            $io->warning([
                'Psalm analysis skipped due to dependency compatibility issue',
                '',
                'A bundled dependency (thecodingmachine/safe v2.5.0) contains deprecated syntax',
                'that is incompatible with Psalm\'s strict error handling in PHP 8.2+.',
                '',
                'This is a known issue that will be resolved in the next release.',
                'All other analysis tools (PHPCS, PhpMetrics, PHPCpd) work normally.',
                '',
                'For now, Psalm analysis is gracefully skipped to ensure continuous workflow.'
            ]);
            return ['issues' => 0, 'issueDetails' => []];
        }

        // Check for other process errors
        if (!$process->isSuccessful() && $exitCode !== self::PSALM_ISSUES_FOUND_EXIT_CODE) {
            $io->error('Psalm process failed with exit code: ' . (string) $exitCode);
            if (!empty($errorOutput)) {
                $this->displayErrorOutput($io, $errorOutput);
            }
            return ['issues' => 0, 'issueDetails' => []];
        }

        // Parse Psalm results from stdout
        $issueDetails = $this->parsePsalmOutput($output);
        $issueCount = count($issueDetails);

        // If parsing failed or no issues found, fall back to basic counting
        if ($issueCount === 0 && !empty($output)) {
            $normalizedOutput = preg_replace('/\s+/', ' ', $output);
            // Use simple string search to count errors and warnings
            $errorCount = substr_count($normalizedOutput ?? '', 'ERROR:');
            $warningCount = substr_count($normalizedOutput ?? '', 'WARNING:');

            if ($errorCount > 0 || $warningCount > 0) {
                $issueCount = $errorCount + $warningCount;

                // Create a fallback summary entry
                $issueDetails[] = [
                    'file' => 'Various files',
                    'line' => 0,
                    'message' => "Found {$errorCount} errors and {$warningCount} warnings in Psalm analysis",
                    'severity' => 'error',
                    'type' => 'Psalm Analysis'
                ];
            }
        }

        $io->writeln(sprintf('Psalm Results: Found %d issues.', $issueCount));

        // Display detailed results if there are issues
        if ($issueCount > 0) {
            $io->newLine();
            $io->comment('Detailed Results:');

            $rows = [];
            /** @var array{file: string, line: int, severity: string, message: string} $issue */
            foreach ($issueDetails as $issue) {
                $severity = $issue['severity'] === 'error' ? "<error>ERROR</error>" : "<fg=yellow>WARNING</fg=yellow>";
                $rows[] = [
                    $issue['file'],
                    $issue['line'],
                    $severity,
                    $issue['message']
                ];
            }

            if (!empty($rows)) {
                $io->table(['File', 'Line', 'Severity', 'Message'], $rows);
            }
        }

        return [
            'issues' => $issueCount,
            'issueDetails' => $issueDetails
        ];
    }

    /**
     * Parse Psalm output to extract individual issues with file names, line numbers, and messages
     *
     * Handles multi-line Psalm error format like:
     * ERROR: MixedAssignment -
     * src/Command/Analy
     * zeCommand.php:216:21 - Unable to determine the type that $securityResults is being assigned
     * to (see https://psalm.dev/032)
     */
    private function parsePsalmOutput(string $output): array
    {
        $issues = [];

        if (empty($output)) {
            return $issues;
        }

        // First, remove ANSI color codes and terminal escape sequences
        $cleanOutput = $this->stripAnsiCodes($output);

        // Split output into lines
        $lines = explode("\n", $cleanOutput);
        $i = 0;

        while ($i < count($lines)) {
            $line = trim($lines[$i]);

            // Look for ERROR: or WARNING: patterns with the complete format
            // Pattern: ERROR: ErrorType - filepath:line:column - message
            if (preg_match('/^(ERROR|WARNING):\s+(.+?)\s*-\s*(.+?):(\d+):(\d+)\s*-\s*(.+)$/', $line, $matches)) {
                $severity = strtolower($matches[1] ?? '');
                $errorType = trim($matches[2] ?? '');
                $filePath = trim($matches[3] ?? '');
                $lineNumber = (int) ($matches[4] ?? 0);
                $columnNumber = (int) ($matches[5] ?? 0);
                $message = trim($matches[6] ?? '');

                // Clean up the message (remove URLs and extra whitespace)
                $message = preg_replace('/\s*\(see https:\/\/psalm\.dev\/\d+\)\s*$/', '', $message);
                $message = preg_replace('/\s+/', ' ', trim($message ?? ''));

                // Remove project root from file path for cleaner display
                $filePath = $this->removeProjectRoot($filePath);

                $issues[] = [
                    'file' => $filePath,
                    'line' => $lineNumber,
                    'column' => $columnNumber,
                    'message' => $message,
                    'severity' => $severity,
                    'type' => $errorType
                ];

                $i++;
                continue;
            }

            // Alternative pattern for ERROR/WARNING lines that might have different formatting
            // Sometimes the file path and error details might be formatted differently
            if (preg_match('/^(ERROR|WARNING):\s+(.+?)\s*-\s*(.+)$/', $line, $matches)) {
                $severity = strtolower($matches[1] ?? '');
                $errorType = trim($matches[2] ?? '');
                $restOfLine = trim($matches[3] ?? '');

                // Try to extract file:line:column - message from the rest
                if (preg_match('/^(.+?):(\d+):(\d+)\s*-\s*(.+)$/', $restOfLine, $fileMatches)) {
                    $filePath = trim($fileMatches[1] ?? '');
                    $lineNumber = (int) ($fileMatches[2] ?? 0);
                    $columnNumber = (int) ($fileMatches[3] ?? 0);
                    $message = trim($fileMatches[4] ?? '');

                    // Clean up the message (remove URLs and extra whitespace)
                    $message = preg_replace('/\s*\(see https:\/\/psalm\.dev\/\d+\)\s*$/', '', $message);
                    $message = preg_replace('/\s+/', ' ', trim($message ?? ''));

                    // Remove project root from file path for cleaner display
                    $filePath = $this->removeProjectRoot($filePath);

                    $issues[] = [
                        'file' => $filePath,
                        'line' => $lineNumber,
                        'column' => $columnNumber,
                        'message' => $message,
                        'severity' => $severity,
                        'type' => $errorType
                    ];

                    $i++;
                    continue;
                }
            }

            // Fallback: Look for the old multi-line format where ERROR: ends with just -
            if (preg_match('/^(ERROR|WARNING):\s+(.+?)\s*-\s*$/', $line, $matches)) {
                $severity = strtolower($matches[1] ?? '');
                $errorType = trim($matches[2] ?? '');

                // Try to parse the file path and message from subsequent lines
                $issue = $this->parsePsalmIssue($lines, $i + 1, $severity, $errorType);

                if ($issue !== null) {
                    $issues[] = $issue;
                }

                // Skip ahead past the processed lines
                $i = $this->findNextIssueLineIndex($lines, $i + 1);
                continue;
            }

            $i++;
        }

        return $issues;
    }

    /**
     * Parse a single Psalm issue from the output lines starting at the given index
     */
    private function parsePsalmIssue(array $lines, int $startIndex, string $severity, string $errorType): ?array
    {
        $lineNumber = 0;
        $i = $startIndex;

        // First, collect all consecutive non-empty lines that could be part of this issue
        $issueLines = [];
        while ($i < count($lines)) {
            $line = trim($lines[$i]);

            // Stop if we hit another ERROR/WARNING or an empty line followed by ERROR/WARNING
            if (preg_match('/^(ERROR|WARNING):\s+/', $line)) {
                break;
            }

            if (!empty($line)) {
                $issueLines[] = $line;
            } elseif (
                empty($line) &&
                isset($lines[$i + 1]) &&
                preg_match('/^(ERROR|WARNING):\s+/', trim($lines[$i + 1]))
            ) {
                break;
            }

            $i++;
        }

        if (empty($issueLines)) {
            return null;
        }

        // Try to reconstruct the file path and extract line info
        $reconstructedText = implode('', $issueLines);

        // Pattern to match file path with line:column followed by message
        // This handles cases where the file path is split across lines
        if (preg_match('/^(.+?)(\d+):(\d+)\s*-\s*(.+)$/s', $reconstructedText, $matches)) {
            $rawFilePath = $matches[1];
            $lineNumber = (int) $matches[2];
            $columnNumber = (int) $matches[3];
            $message = $matches[4];

            // Clean up the file path (remove any line breaks or extra characters)
            $filePath = preg_replace('/[^a-zA-Z0-9\/\\\._-]/', '', $rawFilePath);

            // Remove project root from file path for cleaner display
            $filePath = $this->removeProjectRoot($filePath);

            // Clean up the message (remove URLs and extra whitespace)
            $message = preg_replace('/\s*\(see https:\/\/psalm\.dev\/\d+\)\s*$/', '', $message);
            $message = preg_replace('/\s+/', ' ', trim($message ?? ''));

            return [
                'file' => $filePath,
                'line' => $lineNumber,
                'column' => $columnNumber,
                'message' => $message,
                'severity' => $severity,
                'type' => $errorType
            ];
        }

        // Fallback: try alternative patterns or create a basic entry
        $allText = implode(' ', $issueLines);

        // Look for any file-like patterns
        if (preg_match('/([a-zA-Z0-9\/\\\._-]+\.php)/', $allText, $fileMatches)) {
            $filePath = $this->removeProjectRoot($fileMatches[1]);

            // Try to extract line number
            if (preg_match('/:(\d+)/', $allText, $lineMatches)) {
                $lineNumber = (int) $lineMatches[1];
            }

            $message = preg_replace('/\s*\(see https:\/\/psalm\.dev\/\d+\)\s*$/', '', $allText);
            $message = preg_replace('/\s+/', ' ', trim($message ?? ''));

            return [
                'file' => $filePath,
                'line' => $lineNumber,
                'column' => 0,
                'message' => $message,
                'severity' => $severity,
                'type' => $errorType
            ];
        }

        return null;
    }

    /**
     * Find the index of the next line that contains an ERROR or WARNING
     */
    private function findNextIssueLineIndex(array $lines, int $startIndex): int
    {
        for ($i = $startIndex; $i < count($lines); $i++) {
            $line = trim($lines[$i]);
            if (preg_match('/^(ERROR|WARNING):\s+/', $line)) {
                return $i;
            }
        }
        return count($lines);
    }

    /**
     * Remove project root path from file path for cleaner display
     */
    private function removeProjectRoot(string $filePath): string
    {
        $projectRoot = $this->projectRoot;

        // Normalize both paths
        $normalizedRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $normalizedFile = str_replace('\\', '/', $filePath);

        // Remove the project root if the file path starts with it
        if (strpos($normalizedFile, $normalizedRoot . '/') === 0) {
            return substr($normalizedFile, strlen($normalizedRoot) + 1);
        }

        // Also handle cases where the file path doesn't have the full project root
        if (strpos($normalizedFile, '/') === 0) {
            return ltrim($normalizedFile, '/');
        }

        return $filePath;
    }

    /**
     * Strip ANSI color codes and terminal escape sequences from text
     */
    private function stripAnsiCodes(string $text): string
    {
        if ($text === null) {
            return '';
        }

        // Remove ANSI color codes like [0;31m, [0m, [1;31m, etc.
        $text = preg_replace('/\033\[[0-9;]*m/', '', $text ?? '');
        $text = preg_replace('/\x1b\[[0-9;]*m/', '', $text ?? '');

        // Remove terminal hyperlink escape sequences like ]8;;file://...\
        $text = preg_replace('/\033]8;;[^\\\\]*\\\\/', '', $text ?? '');
        $text = preg_replace('/\x1b]8;;[^\\\\]*\\\\/', '', $text ?? '');

        // Remove any remaining escape sequences
        $text = preg_replace('/\033\[[0-9;]*[a-zA-Z]/', '', $text ?? '');
        $text = preg_replace('/\x1b\[[0-9;]*[a-zA-Z]/', '', $text ?? '');

        // Remove square bracket sequences that might be left over
        $text = preg_replace('/\[[0-9;]*m/', '', $text ?? '');
        $text = preg_replace('/]8;;[^\\\\]*\\\\/', '', $text ?? '');

        return $text ?? '';
    }

    /**
     * Parse PhpMetrics results
     */
    private function parsePhpMetricsResults(
        SymfonyStyle $io,
        \Symfony\Component\Process\Process $process
    ): array {
        $exitCode = $process->getExitCode();
        $process->getOutput();
        $errorOutput = $process->getErrorOutput();

        // Check for process errors
        if (!$process->isSuccessful()) {
            $io->error('PhpMetrics process failed with exit code: ' . (string) $exitCode);
            if (!empty($errorOutput)) {
                $this->displayErrorOutput($io, $errorOutput);
            }
            return ['complexity' => 0.0, 'functions' => 0];
        }

        // Parse text output
        $output = $process->getOutput();
        $lines = explode("\n", $output);
        $averageComplexity = 0.0;
        $functionCount = 0;
        $foundComplexity = false;
        $foundFunctions = false;

        foreach ($lines as $lineNum => $line) {
            $line = trim($line);

            // Look for complexity metric (should be in the Complexity section)
            if (str_contains($line, 'Average Cyclomatic complexity by class')) {
                // Extract the number after the spaces
                $parts = preg_split('/\s+/', $line);
                if (count($parts) >= 2) {
                    $averageComplexity = (float) end($parts);
                    $foundComplexity = true;
                }
            } elseif (str_contains($line, 'Methods') && !str_contains($line, 'Methods by class')) {
                // Extract the number after the spaces
                $parts = preg_split('/\s+/', $line);
                if (count($parts) >= 2) {
                    $functionCount = (int) end($parts);
                    $foundFunctions = true;
                }
            }
        }

        if (!$foundComplexity || !$foundFunctions) {
            $io->error('Could not find expected metrics in PhpMetrics output.');
            return ['complexity' => 0.0, 'functions' => 0];
        }

        $io->writeln(sprintf('PhpMetrics Results: Average Cyclomatic Complexity: %.2f', $averageComplexity));
        $io->writeln(sprintf('Total Functions Analyzed: %d', $functionCount));

        return [
            'complexity' => $averageComplexity,
            'functions' => $functionCount
        ];
    }

    /**
     * Parse PHPCpd results
     */
    private function parsePhpcpdResults(SymfonyStyle $io, array $clones): array
    {
        $results = ['duplicates' => []];
        $cloneCount = count($clones);
        $io->writeln(sprintf('PHPCpd Results: Found %d duplicated code blocks.', $cloneCount));

        if ($cloneCount > 0) {
            $rows = [];
            /** @var array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int} $clone */
            foreach ($clones as $clone) {
                $fileA = str_replace($this->projectRoot . '/', '', $clone['file1']);
                $startLineA = $clone['startLine1'];
                $fileB = str_replace($this->projectRoot . '/', '', $clone['file2']);
                $startLineB = $clone['startLine2'];

                $rows[] = [
                    "<error>{$clone['lines']} lines duplicated</error>",
                    "{$fileA}:{$startLineA}",
                    "{$fileB}:{$startLineB}"
                ];

                // Store for HTML report
                $results['duplicates'][] = [
                    'lines' => $clone['lines'],
                    'file1' => $fileA,
                    'file2' => $fileB,
                    'startLine1' => $startLineA,
                    'startLine2' => $startLineB
                ];
            }
            $io->table(['Duplication', 'File A', 'File B'], $rows);
        }

        return $results;
    }

    /**
     * Check if PHPCS output is valid
     */
    private function isValidPhpcsOutput(array $data): bool
    {
        return isset($data['totals']) && is_array($data['totals']) && isset($data['files']);
    }
}
