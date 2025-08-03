<?php

namespace Sentinel\Command;

use RuntimeException;
use SebastianBergmann\PHPCPD\CodeClone;
use Sentinel\Runner\PhpcsRunner;
use Sentinel\Runner\PsalmRunner;
use Sentinel\Runner\PhpMetricsRunner;
use Sentinel\Runner\PhpcpdRunner;
use Sentinel\Utils\TempFileCleanupTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'analyze',
    description: 'Analyzes a given directory for code quality issues.',
)]
class AnalyzeCommand extends Command
{
    use TempFileCleanupTrait;

    private const array PHPCS_VIOLATIONS_FOUND_EXIT_CODES = [1, 2];
    private const int PSALM_ISSUES_FOUND_EXIT_CODE = 2;
    private const string CONTROL_CHARS_EXCEPT_NEWLINE_TAB_REGEX = '/[^\P{C}\n\t]+/u';
    private const int MAX_ERROR_OUTPUT_LENGTH = 1000;
    private const string PHPMETRICS_CLASS_TYPE = 'Hal\\Metric\\ClassMetric';
    private string $projectRoot;

    public function __construct()
    {
        parent::__construct();
        $this->projectRoot = $this->findProjectRoot();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::REQUIRED, 'The path to the directory or file to analyze.')
            ->addOption('timeout', 't', InputOption::VALUE_REQUIRED, 'The timeout for the process in seconds.', 300)
            ->addOption('standard', 's', InputOption::VALUE_REQUIRED, 'The PHPCS coding standard to use.', 'PSR12')
            ->addOption(
                'ignore',
                'i',
                InputOption::VALUE_REQUIRED,
                'PHPCS: Comma-separated list of patterns to ignore.',
                null
            )
            ->addOption(
                'min-lines',
                'l',
                InputOption::VALUE_REQUIRED,
                'PHPCpd: Minimum number of identical lines to consider a clone.',
                5
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var string $path */
        $path = $input->getArgument('path');
        $realpath = realpath($path);

        if ($realpath === false) {
            $io->error("The specified path does not exist: " . $path);
            return Command::FAILURE;
        }

        $io->title('Sentinel AI');
        $io->section('Analyzing: ' . $realpath);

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
        $this->displayPhpcsResults($io, $phpcsProcess);
        $io->newLine();

        // --- 2. Run Psalm ---
        $io->comment('Running Psalm for static analysis...');
        $psalmRunner = new PsalmRunner($this->projectRoot);
        $psalmProcess = $psalmRunner->run($realpath, $timeout);
        $this->displayPsalmResults($io, $psalmProcess);
        // --- End of Psalm Logic ---

        // --- 3. Run PhpMetrics ---
        $io->comment('Running PhpMetrics for complexity analysis...');
        $phpMetricsRunner = new PhpMetricsRunner($this->projectRoot);
        $phpMetricsResult = $phpMetricsRunner->run($realpath, $timeout);
        $process = $phpMetricsResult['process'];
        $reportPath = $phpMetricsResult['reportPath'];
        $tempDir = $phpMetricsResult['tempDir'];
        $this->displayPhpMetricsResults($io, $process, $reportPath, $tempDir);
        // --- End of PhpMetrics Logic ---

        // --- 4. Run PHPCpd ---
        $io->comment('Running PHPCpd for duplicated code detection...');
        $phpcpdRunner = new PhpcpdRunner();
        // For now, we will exclude the vendor directory by default.
        // In the future, this could be made configurable.
        $minLines = (int) $input->getOption('min-lines');
        $clones = $phpcpdRunner->run($realpath, ['vendor'], $minLines);
        $this->displayPhpcpdResults($io, $clones);
        // --- End of PHPCpd Logic ---

        $io->success('Analysis complete!');
        return Command::SUCCESS;
    }

    private function displayPhpcsResults(SymfonyStyle $io, Process $process): void
    {
        $exitCode = $process->getExitCode();
        if (!$process->isSuccessful() && !in_array($exitCode, self::PHPCS_VIOLATIONS_FOUND_EXIT_CODES)) {
            $io->error('PHP_CodeSniffer process failed with exit code: ' . (string) $exitCode);
            $this->displayErrorOutput($io, $process->getErrorOutput());
            return;
        }

        $cleanJsonOutput = $this->extractFirstJsonObject($process->getOutput());
        if (empty(trim($cleanJsonOutput))) {
            $io->note('PHP_CodeSniffer produced no output.');
            return;
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($cleanJsonOutput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error(
                'PHP_CodeSniffer failed to run or produced invalid JSON output. Error: '
                . json_last_error_msg()
            );
            return;
        }

        if ($data === null || !$this->isValidPhpcsOutput($data)) {
            $io->error('The JSON output from PHP_CodeSniffer was not in the expected format.');
            return;
        }

        /** @var array<string, mixed> $data */
        /** @var array<string, mixed> $totals */
        $totals = $data['totals'];
        $errorCount = (int) $totals['errors'];
        $warningCount = (int) $totals['warnings'];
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
                }
            }
            $io->table(['File', 'Line', 'Type', 'Message'], $rows);
        }
    }

    private function displayPsalmResults(SymfonyStyle $io, Process $process): void
    {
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
            return;
        }

        if (!$process->isSuccessful() && $exitCode !== self::PSALM_ISSUES_FOUND_EXIT_CODE) {
            $io->error('Psalm process failed with exit code: ' . (string) $exitCode);
            $this->displayErrorOutput($io, $errorOutput);
            return;
        }

        $output = $process->getOutput();
        if (empty(trim($output))) {
            $io->note('Psalm produced no output.');
            return;
        }

        /** @var array<int, array<string, mixed>>|null $issues */
        $issues = json_decode($output, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error(
                'Psalm failed to run or produced invalid JSON output. Error: '
                . json_last_error_msg()
            );
            return;
        }

        if ($issues === null) {
            $io->note('Psalm produced no issues.');
            return;
        }

        $issueCount = count($issues);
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
            }
            $io->table(['File', 'Line', 'Severity', 'Message'], $rows);
        }
    }

    private function isValidPhpcsOutput(array $data): bool
    {
        return isset($data['totals'], $data['totals']['errors'], $data['totals']['warnings']);
    }

    private function findProjectRoot(): string
    {
        $currentDir = getcwd() ?: __DIR__;
        while ($currentDir !== dirname($currentDir)) {
            if (file_exists($currentDir . '/composer.json')) {
                return $currentDir;
            }
            $currentDir = dirname($currentDir);
        }
        $cwd = getcwd();
        if ($cwd === false) {
            throw new RuntimeException('Unable to determine the current working directory.');
        }
        return $cwd;
    }

    private function displayPhpMetricsResults(
        SymfonyStyle $io,
        Process $process,
        string $reportPath,
        string $tempDir
    ): void {
        try {
            if (!$process->isSuccessful()) {
                $io->error('PhpMetrics process failed with exit code: ' . (string) $process->getExitCode());
                $this->displayErrorOutput($io, $process->getErrorOutput());
                return;
            }

            if (!file_exists($reportPath)) {
                $io->error('PhpMetrics report file was not created.');
                return;
            }

            $jsonContent = file_get_contents($reportPath);
            if ($jsonContent === false) {
                $io->error('Could not read PhpMetrics report file.');
                return;
            }

            /** @var array<string, mixed>|null $data */
            $data = json_decode($jsonContent, true);

            if ($data === null) {
                $io->error('Failed to decode JSON from PhpMetrics report: ' . json_last_error_msg());
                return;
            }

            // Extract complexity information from JSON data for more reliable parsing
            $averageComplexity = $this->extractAverageComplexityFromJson($data);
            $functionCount = $this->extractFunctionCountFromJson($data);

            $io->writeln('PhpMetrics Results:');
            $io->writeln('Average Cyclomatic Complexity: ' . number_format($averageComplexity, 2));

            if ($functionCount > 0) {
                $io->writeln('Total Functions Analyzed: ' . $functionCount);
            }
        } finally {
            // Clean up the temporary directory and all its contents in all cases
            $this->cleanupTempDirectory($tempDir, $io);
        }
    }

    /**
     * @param array<array-key, array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int}>
     * $clones
     */
    private function displayPhpcpdResults(SymfonyStyle $io, array $clones): void
    {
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
            }
            $io->table(['Duplication', 'File A', 'File B'], $rows);
        }
    }

    /**
     * Extract the overall average cyclomatic complexity across all classes from PhpMetrics JSON data.
     */
    private function extractAverageComplexityFromJson(array $data): float
    {
        $sum = 0.0;
        $count = 0;

        // Iterate through all entries to find class objects with 'ccn' (cyclomatic complexity)
        /** @var mixed $item */
        foreach ($data as $item) {
            if (is_array($item) && isset($item['_type']) && $item['_type'] === self::PHPMETRICS_CLASS_TYPE) {
                if (isset($item['ccn'])) {
                    /** @var mixed $complexityValue */
                    $complexityValue = $item['ccn'];
                    if (is_numeric($complexityValue)) {
                        $sum += (float) $complexityValue;
                        $count++;
                    }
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

        // Iterate through all entries to find class objects and count their methods
        /** @var mixed $item */
        foreach ($data as $item) {
            if (is_array($item) && isset($item['_type']) && $item['_type'] === self::PHPMETRICS_CLASS_TYPE) {
                if (isset($item['nbMethods'])) {
                    /** @var mixed $methodsValue */
                    $methodsValue = $item['nbMethods'];
                    if (is_numeric($methodsValue)) {
                        $totalMethods += (int) $methodsValue;
                    }
                }
            }
        }

        return $totalMethods;
    }

    private function extractFirstJsonObject(string $output): string
    {
        $lines = explode("\n", $output);
        $jsonLines = [];
        $braceCount = 0;
        $inJson = false;
        foreach ($lines as $line) {
            if (preg_match('/^(WARNING\b.*|---.*)$/i', $line)) {
                continue;
            }
            $braceCount += substr_count($line, '{') - substr_count($line, '}');
            if (str_contains($line, '{') && !$inJson) {
                $inJson = true;
            }
            if ($inJson) {
                $jsonLines[] = $line;
            }
            if ($inJson && $braceCount === 0) {
                break;
            }
        }
        return implode("\n", $jsonLines);
    }

    private function displayErrorOutput(SymfonyStyle $io, string $errorOutput): void
    {
        $sanitizedErrorOutput = preg_replace(self::CONTROL_CHARS_EXCEPT_NEWLINE_TAB_REGEX, '', $errorOutput);
        if ($sanitizedErrorOutput === null) {
            $io->warning('Failed to sanitize error output');
            $sanitizedErrorOutput = '';
        }
        if (mb_strlen($sanitizedErrorOutput) > self::MAX_ERROR_OUTPUT_LENGTH) {
            $sanitizedErrorOutput = mb_substr($sanitizedErrorOutput, 0, self::MAX_ERROR_OUTPUT_LENGTH)
                . "\n[...truncated...]";
        }
        $io->text('Error output: ' . $sanitizedErrorOutput);
    }
}
