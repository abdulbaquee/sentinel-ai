<?php

namespace Sentinel\Command;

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
    /**
     * Maximum number of characters to display in error output for debugging.
     * This provides enough context to identify JSON parsing issues without
     * overwhelming the user with extremely long output.
     */
    private const MAX_ERROR_OUTPUT_LENGTH = 500;

    private string $projectRoot;

    public function __construct()
    {
        parent::__construct();
        $this->projectRoot = dirname(__DIR__, 2);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::REQUIRED, 'The path to the directory or file to analyze.')
            // The timeout option allows users to limit how long the analysis process can run,
            // preventing hangs or excessive resource usage.
            ->addOption(
                name: 'timeout',
                shortcut: 't',
                mode: InputOption::VALUE_REQUIRED,
                description: 'The timeout for the process in seconds.',
                default: 300
            )
            ->addOption(
                name: 'standard',
                shortcut: 's',
                mode: InputOption::VALUE_REQUIRED,
                description: 'The coding standard to use (e.g., PSR12, PSR2, Squiz, etc.).',
                default: 'PSR12'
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

        $phpcsPath = $this->projectRoot . '/vendor/bin/phpcs';

        if (!is_file($phpcsPath) || !is_executable($phpcsPath)) {
            $io->error(
                "PHP_CodeSniffer binary not found or not executable at: " . $phpcsPath
            );
            $io->text("Please ensure dependencies are installed: composer install");
            return Command::FAILURE;
        }

        $standard = $input->getOption('standard');
        $process = new Process([
            $phpcsPath,
            $realpath,
            '--report=json',
            '--standard=' . $standard,
            '--no-colors'
        ]);

        $timeout = (int) $input->getOption('timeout');
        $process->setTimeout($timeout);

        $io->comment('Running PHP_CodeSniffer with ' . $standard . ' standard...');
        $process->run();

        $jsonOutput = $process->getOutput();
        $errorOutput = $process->getErrorOutput();

        // Check if there were any errors during execution
        // PHP_CodeSniffer returns exit code 2 when violations are found, which is normal
        if (!$process->isSuccessful() && $process->getExitCode() !== 2) {
            $io->error('PHP_CodeSniffer process failed with exit code: ' . $process->getExitCode());
            if (!empty($errorOutput)) {
                $io->text('Error output: ' . $errorOutput);
            }
            return Command::FAILURE;
        }

        // Extract the first JSON object from the output using regex
        $cleanJsonOutput = '';
        if (preg_match('/({.*})/s', $jsonOutput, $matches)) {
            $cleanJsonOutput = $matches[1];
        }
        if (empty(trim($cleanJsonOutput))) {
            $io->note(
                'PHP_CodeSniffer produced no output. This might mean no PHP files were found.'
            );
            $io->success('Analysis complete!');
            return Command::SUCCESS;
        }

        $data = json_decode($cleanJsonOutput, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error(
                'PHP_CodeSniffer failed to run or produced invalid JSON output. Error: '
                . json_last_error_msg()
            );
            if (!empty($errorOutput)) {
                $io->text('Error output: ' . $errorOutput);
            }
            $io->text(
                'Raw output (first ' . self::MAX_ERROR_OUTPUT_LENGTH . ' chars): '
                . substr($cleanJsonOutput, 0, self::MAX_ERROR_OUTPUT_LENGTH)
            );
            return Command::FAILURE;
        }

        if (!$this->isValidPhpcsOutput($data)) {
            $io->error('The JSON output from PHP_CodeSniffer was not in the expected format.');
            return Command::FAILURE;
        }

        $io->writeln('PHP_CodeSniffer Results:');
        $totals = $data['totals'];
        $io->writeln(
            sprintf(
                'Found %d errors and %d warnings.',
                $totals['errors'],
                $totals['warnings']
            )
        );

        $io->success('Analysis complete!');

        return Command::SUCCESS;
    }

    /**
     * Validates that the PHP_CodeSniffer output contains the expected structure.
     */
    private function isValidPhpcsOutput(array $data): bool
    {
        if (
            !isset($data['totals']) ||
            !is_array($data['totals']) ||
            !isset($data['totals']['errors']) ||
            !isset($data['totals']['warnings'])
        ) {
            return false;
        }
        return true;
    }
}
