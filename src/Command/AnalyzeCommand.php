<?php

namespace Sentinel\Command;

use RuntimeException;
use Sentinel\Runner\PhpcsRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Process\Process;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'analyze',
    description: 'Analyzes a given directory for code quality issues.',
)]
class AnalyzeCommand extends Command
{
    private const PHPCS_VIOLATIONS_FOUND_EXIT_CODES = [1, 2];
    private const CONTROL_CHARS_EXCEPT_NEWLINE_TAB_REGEX = '/[^\P{C}\n\t]+/u';
    private const MAX_ERROR_OUTPUT_LENGTH = 1000;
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
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = $input->getArgument('path');
        $realpath = realpath($path);

        if ($realpath === false) {
            $io->error("The specified path does not exist: " . $path);
            return Command::FAILURE;
        }

        $io->title('Sentinel AI');
        $io->section('Analyzing: ' . $realpath);

        $io->comment('Running PHP_CodeSniffer...');
        $phpcsRunner = new PhpcsRunner($this->projectRoot);
        $phpcsProcess = $phpcsRunner->run(
            $realpath,
            $input->getOption('standard'),
            $input->getOption('ignore'),
            (int) $input->getOption('timeout')
        );

        $this->displayPhpcsResults($io, $phpcsProcess);

        $io->success('Analysis complete!');
        return Command::SUCCESS;
    }

    private function displayPhpcsResults(SymfonyStyle $io, Process $process): void
    {
        $exitCode = $process->getExitCode();
        if (
            !$process->isSuccessful()
            && !in_array($exitCode, self::PHPCS_VIOLATIONS_FOUND_EXIT_CODES)
        ) {
            $io->error('PHP_CodeSniffer process failed with exit code: ' . $exitCode);
            $errorOutput = $process->getErrorOutput();
            // Sanitize: remove control characters except newline and tab
            $sanitizedErrorOutput = preg_replace(self::CONTROL_CHARS_EXCEPT_NEWLINE_TAB_REGEX, '', $errorOutput);
            if ($sanitizedErrorOutput === null) {
                $io->warning(
                    'Failed to sanitize error output (removal of control characters except newline and tab) '
                    . 'due to a regular expression error.' .
                    "\nOriginal error output: " . $errorOutput .
                    "\nRegex pattern used: " . self::CONTROL_CHARS_EXCEPT_NEWLINE_TAB_REGEX
                );
                $sanitizedErrorOutput = '';
            }

            if (mb_strlen($sanitizedErrorOutput) > self::MAX_ERROR_OUTPUT_LENGTH) {
                $sanitizedErrorOutput = mb_substr($sanitizedErrorOutput, 0, self::MAX_ERROR_OUTPUT_LENGTH)
                    . "\n[...truncated...]";
            }
            $io->text('Error output: ' . $sanitizedErrorOutput);
            return;
        }

        $cleanJsonOutput = $this->extractFirstJsonObject($process->getOutput());
        if (empty(trim($cleanJsonOutput))) {
            $io->note(
                'PHP_CodeSniffer produced no output. This might mean that no PHP files were found in the analyzed '
                . 'directory.'
            );
            return;
        }

        $data = json_decode($cleanJsonOutput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error(
                'PHP_CodeSniffer failed to run or produced invalid JSON output. Error: '
                . json_last_error_msg()
            );
            return;
        }

        if (!$this->isValidPhpcsOutput($data)) {
            $io->error('The JSON output from PHP_CodeSniffer was not in the expected format.');
            return;
        }

        $totals = $data['totals'];
        $errorCount = $totals['errors'];
        $warningCount = $totals['warnings'];

        $io->writeln(sprintf('PHP_CodeSniffer Results: Found %d errors and %d warnings.', $errorCount, $warningCount));

        if ($errorCount > 0 || $warningCount > 0) {
            $rows = [];
            foreach ($data['files'] as $filename => $fileData) {
                foreach ($fileData['messages'] as $message) {
                    $relativePath = str_replace($this->projectRoot . '/', '', $filename);
                    $type = $message['type'] === 'ERROR'
                        ? "<error>{$message['type']}</error>"
                        : "<fg=yellow>{$message['type']}</fg=yellow>";
                    $rows[] = [$relativePath, $message['line'], $type, $message['message']];
                }
            }
            $io->table(['File', 'Line', 'Type', 'Message'], $rows);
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

    private function extractFirstJsonObject(string $output): string
    {
        $lines = explode("\n", $output);
        $jsonLines = [];
        $braceCount = 0;
        $inJson = false;

        foreach ($lines as $line) {
            // Skip deprecation warning lines
            if (preg_match('/^(WARNING\b.*|---.*)$/i', $line)) {
                continue;
            }

            // Count braces to handle nested structures correctly
            $braceCount += substr_count($line, '{') - substr_count($line, '}');

            // Start collecting JSON when we find the opening brace
            if (strpos($line, '{') !== false && !$inJson) {
                $inJson = true;
            }

            if ($inJson) {
                $jsonLines[] = $line;
            }

            // Stop when we've found a complete JSON object
            if ($inJson && $braceCount === 0) {
                break;
            }
        }

        return implode("\n", $jsonLines);
    }
}
