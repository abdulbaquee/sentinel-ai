<?php

namespace Sentinel\Command;

use Sentinel\Runner\PhpcsRunner;
use Sentinel\Runner\PsalmRunner;
use Sentinel\Runner\PhpMetricsRunner;
use Sentinel\Runner\PhpcpdRunner;
use Sentinel\Utils\HtmlReportGenerator;
use Sentinel\Utils\TempFileCleanupTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;
use Exception;

#[AsCommand(
    name: 'analyze',
    description: 'Analyzes a given directory for code quality issues.',
)]
class AnalyzeCommand extends BaseCommand
{
    use TempFileCleanupTrait;

    private const array PHPCS_VIOLATIONS_FOUND_EXIT_CODES = [1, 2];
    private const int PSALM_ISSUES_FOUND_EXIT_CODE = 2;
    private const string CONTROL_CHARS_EXCEPT_NEWLINE_TAB_REGEX = '/[^\P{C}\n\t]+/u';
    private const int MAX_ERROR_OUTPUT_LENGTH = 1000;
    private const string PHPMETRICS_CLASS_TYPE = 'Hal\\Metric\\ClassMetric';

    protected function configure(): void
    {
        $this->configureCommonOptions();
        $this->addOption(
            'min-lines',
            'l',
            InputOption::VALUE_REQUIRED,
            'PHPCpd: Minimum number of identical lines to consider a clone.',
            5
        );
        $this->addOption(
            'html-report',
            null,
            InputOption::VALUE_REQUIRED,
            'Generate additional HTML report at custom location (reports are automatically generated in sentinel-ai-reports/YYYY-MM-DD/).'
        );

        $this->addOption(
            'no-open',
            null,
            InputOption::VALUE_NONE,
            'Do not automatically open the HTML report in browser.'
        );
    }

    /** @psalm-suppress UnusedVariable */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $realpath = $this->validatePath($input, $io);

        if ($realpath === false) {
            return Command::FAILURE;
        }

        $io->title('Sentinel AI');
        $io->section('Analyzing: ' . $realpath);

        // Initialize results arrays for HTML report
        /** @var array{errors: int, warnings: int, issues: array} $phpcsResults */
        $phpcsResults = []; // @psalm-suppress UnusedVariable
        /** @var array{issues: int, issueDetails: array} $psalmResults */
        $psalmResults = []; // @psalm-suppress UnusedVariable
        /** @var array{complexity: float, functions: int} $phpMetricsResults */
        $phpMetricsResults = []; // @psalm-suppress UnusedVariable
        /** @var array{duplicates: array} $phpcpdResults */
        $phpcpdResults = []; // @psalm-suppress UnusedVariable

        // These variables are used in generateHtmlReport() calls below

        // --- Run PHPCS ---
        $io->comment('Running PHP_CodeSniffer...');
        $phpcsRunner = new PhpcsRunner($this->projectRoot);
        /** @var string $standard */
        $standard = $input->getOption('standard');
        /** @var string|null $ignore */
        $ignore = $input->getOption('ignore');
        $timeout = (int) $input->getOption('timeout');
        $phpcsProcess = $phpcsRunner->run(
            $realpath,
            $standard,
            $ignore,
            $timeout
        );
        $phpcsResults = $this->displayPhpcsResults($io, $phpcsProcess);
        $io->newLine();

        // --- 2. Run Psalm ---
        $io->comment('Running Psalm for static analysis...');
        $psalmRunner = new PsalmRunner($this->projectRoot);
        $psalmProcess = $psalmRunner->run($realpath, $timeout);
        $psalmResults = $this->displayPsalmResults($io, $psalmProcess);
        // --- End of Psalm Logic ---

        // --- 3. Run PhpMetrics ---
        $io->comment('Running PhpMetrics for complexity analysis...');
        $phpMetricsRunner = new PhpMetricsRunner($this->projectRoot);
        $phpMetricsResult = $phpMetricsRunner->run($realpath, $timeout);
        $process = $phpMetricsResult['process'];
        $reportPath = $phpMetricsResult['reportPath'];
        $tempDir = $phpMetricsResult['tempDir'];
        $phpMetricsResults = $this->displayPhpMetricsResults($io, $process, $reportPath, $tempDir);
        // --- End of PhpMetrics Logic ---

        // --- 4. Run PHPCpd ---
        $io->comment('Running PHPCpd for duplicated code detection...');
        $phpcpdRunner = new PhpcpdRunner();
        // For now, we will exclude the vendor directory by default.
        // In the future, this could be made configurable.
        $minLines = (int) $input->getOption('min-lines');
        $clones = $phpcpdRunner->run($realpath, ['vendor'], $minLines);
        $phpcpdResults = $this->displayPhpcpdResults($io, $clones);
        // --- End of PHPCpd Logic ---

        // Always generate HTML report automatically
        $htmlReportPath = $this->generateUniqueReportPath($realpath);
        $this->generateHtmlReport($io, $realpath, $phpcsResults, $psalmResults, $phpMetricsResults, $phpcpdResults, $htmlReportPath);

        // Open the HTML report in default browser (unless --no-open is specified)
        if (!$input->getOption('no-open')) {
            $this->openHtmlReport($io, $htmlReportPath);
        }

        // Also generate custom HTML report if requested
        /** @var string|null $customHtmlReportPath */
        $customHtmlReportPath = $input->getOption('html-report');
        if ($customHtmlReportPath !== null) {
            $this->generateHtmlReport($io, $realpath, $phpcsResults, $psalmResults, $phpMetricsResults, $phpcpdResults, $customHtmlReportPath);
        }

        $io->success('Analysis complete!');
        return Command::SUCCESS;
    }

    private function displayPhpcsResults(SymfonyStyle $io, Process $process): array
    {
        $results = ['errors' => 0, 'warnings' => 0, 'issues' => []];

        $exitCode = $process->getExitCode();
        if (!$process->isSuccessful() && !in_array($exitCode, self::PHPCS_VIOLATIONS_FOUND_EXIT_CODES)) {
            $io->error('PHP_CodeSniffer process failed with exit code: ' . (string) $exitCode);
            $this->displayErrorOutput($io, $process->getErrorOutput());
            return $results;
        }

        $cleanJsonOutput = $this->extractFirstJsonObject($process->getOutput());
        if (empty(trim($cleanJsonOutput))) {
            $io->note('PHP_CodeSniffer produced no output.');
            return $results;
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($cleanJsonOutput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error(
                'PHP_CodeSniffer failed to run or produced invalid JSON output. Error: '
                . json_last_error_msg()
            );
            return $results;
        }

        if ($data === null || !$this->isValidPhpcsOutput($data)) {
            $io->error('The JSON output from PHP_CodeSniffer was not in the expected format.');
            return $results;
        }

        /** @var array<string, mixed> $data */
        /** @var array<string, mixed> $totals */
        $totals = $data['totals'];
        $errorCount = (int) $totals['errors'];
        $warningCount = (int) $totals['warnings'];
        $results['errors'] = $errorCount;
        $results['warnings'] = $warningCount;

        $io->writeln(sprintf('PHP_CodeSniffer Results: Found %d errors and %d warnings.', $errorCount, $warningCount));

        if ($errorCount > 0 || $warningCount > 0) {
            $rows = [];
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
                    $rows[] = [$relativePath, $line, $type, $messageText];

                    // Store for HTML report
                    $results['issues'][] = [
                        'file' => $relativePath,
                        'line' => $line,
                        'type' => $messageType,
                        'message' => $messageText
                    ];
                }
            }
            $io->table(['File', 'Line', 'Type', 'Message'], $rows);
        }

        return $results;
    }

    private function displayPsalmResults(SymfonyStyle $io, Process $process): array
    {
        $results = ['issues' => 0, 'issueDetails' => []];

        $exitCode = $process->getExitCode();
        $errorOutput = $process->getErrorOutput();

        // Check if it's a PHP version issue using exit code or robust error message matching
        // Psalm does not provide a dedicated exit code for PHP version incompatibility as of 2024-06,
        // so we use a regex to match possible error message variants.
        if (
            preg_match(
                '/Psalm requires PHP >= ([0-9\.]+), but you are running PHP ([0-9\.]+)/i',
                $errorOutput,
                $matches
            )
        ) {
            // Try to extract required and current PHP versions from the error output
            $requiredVersion = $matches[1] ?? null;
            $currentVersion = $matches[2] ?? null;
            $io->warning(
                'Psalm skipped: PHP version requirement not met. '
                . 'Psalm requires PHP >= ' . ($requiredVersion ?? '[unknown]') . ', but you are running PHP '
                . ($currentVersion ?? '[unknown]') . '. '
                . 'Consider upgrading PHP or using a compatible Psalm version.'
            );
            return $results;
        }

        if (!$process->isSuccessful() && $exitCode !== self::PSALM_ISSUES_FOUND_EXIT_CODE) {
            $io->error('Psalm process failed with exit code: ' . (string) $exitCode);
            $this->displayErrorOutput($io, $errorOutput);
            return $results;
        }

        $output = $process->getOutput();
        if (empty(trim($output))) {
            $io->note('Psalm produced no output.');
            return $results;
        }

        /** @var array<int, array<string, mixed>>|null $issues */
        $issues = json_decode($output, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error(
                'Psalm failed to run or produced invalid JSON output. Error: '
                . json_last_error_msg()
            );
            return $results;
        }

        if ($issues === null) {
            $io->note('Psalm produced no issues.');
            return $results;
        }

        $issueCount = count($issues);
        $results['issues'] = $issueCount;

        $io->writeln(sprintf('Psalm Results: Found %d issues.', $issueCount));

        if ($issueCount > 0) {
            $rows = [];
            foreach ($issues as $issue) {
                /** @var array<string, mixed> $issue */
                /** @var string $filePath */
                $filePath = $issue['file_path'];
                $relativePath = str_replace($this->projectRoot . '/', '', $filePath);
                /** @var int $lineFrom */
                $lineFrom = $issue['line_from'];
                /** @var string $severity */
                $severity = $issue['severity'];
                /** @var string $message */
                $message = $issue['message'];
                $rows[] = [
                    $relativePath,
                    $lineFrom,
                    "<error>{$severity}</error>",
                    $message
                ];

                // Store for HTML report
                $results['issueDetails'][] = [
                    'file' => $relativePath,
                    'line' => $lineFrom,
                    'severity' => $severity,
                    'message' => $message
                ];
            }
            $io->table(['File', 'Line', 'Severity', 'Message'], $rows);
        }

        return $results;
    }

    private function isValidPhpcsOutput(array $data): bool
    {
        return isset($data['totals'], $data['totals']['errors'], $data['totals']['warnings']);
    }



    private function displayPhpMetricsResults(
        SymfonyStyle $io,
        Process $process,
        string $reportPath,
        string $tempDir
    ): array {
        $results = ['complexity' => 0.0, 'functions' => 0];

        try {
            if (!$process->isSuccessful()) {
                $io->error('PhpMetrics process failed with exit code: ' . (string) $process->getExitCode());
                $this->displayErrorOutput($io, $process->getErrorOutput());
                return $results;
            }

            if (!file_exists($reportPath)) {
                $io->error('PhpMetrics report file was not created.');
                return $results;
            }

            $jsonContent = file_get_contents($reportPath);
            if ($jsonContent === false) {
                $io->error('Could not read PhpMetrics report file.');
                return $results;
            }

            /** @var array<string, mixed>|null $data */
            $data = json_decode($jsonContent, true);

            if ($data === null) {
                $io->error('Failed to decode JSON from PhpMetrics report: ' . json_last_error_msg());
                return $results;
            }

            // Extract complexity information from JSON data for more reliable parsing
            $averageComplexity = $this->extractAverageComplexityFromJson($data);
            $functionCount = $this->extractFunctionCountFromJson($data);

            $results['complexity'] = $averageComplexity;
            $results['functions'] = $functionCount;

            $io->writeln('PhpMetrics Results:');
            $io->writeln('Average Cyclomatic Complexity: ' . number_format($averageComplexity, 2));

            if ($functionCount > 0) {
                $io->writeln('Total Functions Analyzed: ' . $functionCount);
            }
        } finally {
            // Clean up the temporary directory and all its contents in all cases
            $this->cleanupTempDirectory($tempDir, $io);
        }

        return $results;
    }

    /**
     * @param array<array-key, array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int}>
     * $clones
     */
    private function displayPhpcpdResults(SymfonyStyle $io, array $clones): array
    {
        $results = ['duplicates' => []];
        $cloneCount = count($clones);
        $io->writeln(sprintf('PHPCpd Results: Found %d duplicated code blocks.', $cloneCount));

        if ($cloneCount > 0) {
            $rows = [];
            foreach ($clones as $clone) {
                $fileA = str_replace($this->projectRoot . '/', '', $clone['file1']);
                $startLineA = $clone['startLine1'];
                $fileB = str_replace($this->projectRoot . '/', '', $clone['file2']);
                $startLineB = $clone['startLine2'];

                $rows[] = [
                    "<error>{$clone['lines']} lines duplicated</error>",
                    "{$fileA}:{$startLineA}",
                    "{$fileB}:{$startLineB}",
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
     * Extract the overall average cyclomatic complexity across all classes from PhpMetrics JSON data.
     */
    private function extractAverageComplexityFromJson(array $data): float
    {
        $sum = 0.0;
        $count = 0;

        // PhpMetrics JSON structure: class names as keys, class data as values
        /** @var array<string, mixed> $data */
        foreach ($data as $_className => $_classData) {
            /** @var array<string, mixed> $classDataArray */
            $classDataArray = (array) $_classData;
            if (isset($classDataArray['ccn'])) {
                /** @var mixed $complexityValue */
                $complexityValue = $classDataArray['ccn'];
                if (is_numeric($complexityValue)) {
                    $sum += (float) $complexityValue;
                    $count++;
                }
            }
        }

        if ($count > 0) {
            return $sum / $count;
        }

        return 0.0;
    }

    /**
     * Extract total function/method count from PhpMetrics JSON data.
     */
    private function extractFunctionCountFromJson(array $data): int
    {
        $totalMethods = 0;

        // PhpMetrics JSON structure: class names as keys, class data as values
        /** @var array<string, mixed> $data */
        foreach ($data as $_className => $_classData) {
            /** @var array<string, mixed> $classDataArray */
            $classDataArray = (array) $_classData;
            if (isset($classDataArray['nbMethods'])) {
                /** @var mixed $methodsValue */
                $methodsValue = $classDataArray['nbMethods'];
                if (is_numeric($methodsValue)) {
                    $totalMethods += (int) $methodsValue;
                }
            }
        }

        return $totalMethods;
    }

    private function generateUniqueReportPath(string $analysisPath): string
    {
        // Create reports directory at project root
        $reportsDir = $this->projectRoot . '/sentinel-ai-reports';
        if (!is_dir($reportsDir)) {
            mkdir($reportsDir, 0755, true);
        }

        // Create date-based subdirectory
        $dateFolder = date('Y-m-d');
        $dateDir = $reportsDir . '/' . $dateFolder;
        if (!is_dir($dateDir)) {
            mkdir($dateDir, 0755, true);
        }

        // Generate unique filename based on analysis path and timestamp
        $timestamp = date('H-i-s');
        $pathHash = substr(md5($analysisPath), 0, 8);

        // Create descriptive filename
        $analysisName = basename($analysisPath);
        if ($analysisName === '.' || $analysisName === $this->projectRoot) {
            $analysisName = 'project';
        }

        $filename = "analysis_{$analysisName}_{$timestamp}_{$pathHash}.html";

        return $dateDir . '/' . $filename;
    }

    private function openHtmlReport(SymfonyStyle $io, string $htmlReportPath): void
    {
        try {
            $absolutePath = realpath($htmlReportPath);
            if ($absolutePath === false) {
                $io->warning('Could not resolve absolute path for HTML report');
                return;
            }

            // Convert to file:// URL
            $fileUrl = 'file://' . $absolutePath;

            // Detect OS and open with appropriate command
            if (PHP_OS_FAMILY === 'Darwin') {
                // macOS
                $process = new Process(['open', $fileUrl]);
            } elseif (PHP_OS_FAMILY === 'Windows') {
                // Windows
                $process = new Process(['cmd', '/c', 'start', '', $fileUrl]);
            } else {
                // Linux and other Unix-like systems
                $process = new Process(['xdg-open', $fileUrl]);
            }

            $process->run();

            if ($process->isSuccessful()) {
                $io->success('HTML report opened in default browser');
            } else {
                $io->warning('Could not open HTML report automatically. Please open manually: ' . $absolutePath);
            }
        } catch (Exception $e) {
            $io->warning('Could not open HTML report automatically: ' . $e->getMessage());
            $io->note('Please open manually: ' . $htmlReportPath);
        }
    }

    private function generateHtmlReport(
        SymfonyStyle $io,
        string $analysisPath,
        array $phpcsResults,
        array $psalmResults,
        array $phpMetricsResults,
        array $phpcpdResults,
        string $htmlReportPath
    ): void {
        try {
            $projectName = basename($this->projectRoot);

            $generator = new HtmlReportGenerator($projectName, $analysisPath);
            $generator->setPhpcsResults($phpcsResults);
            $generator->setPsalmResults($psalmResults);
            $generator->setPhpMetricsResults($phpMetricsResults);
            $generator->setPhpcpdResults($phpcpdResults);

            $html = $generator->generateHtml();

            // Ensure directory exists
            $directory = dirname($htmlReportPath);
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            // Write HTML file
            if (file_put_contents($htmlReportPath, $html) !== false) {
                // Copy CSS file to the same directory as the HTML report
                $generator->copyCssFile($htmlReportPath);
                $io->success("HTML report generated successfully: {$htmlReportPath}");
            } else {
                $io->error("Failed to write HTML report to: {$htmlReportPath}");
            }
        } catch (\Exception $e) {
            $io->error("Failed to generate HTML report: " . $e->getMessage());
        }
    }
}
