<?php

namespace Sentinel\Command;

use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'autofix',
    description: 'Automatically fixes code style issues using PHP_CodeSniffer Beautifier.',
)]
class AutofixCommand extends BaseCommand
{
    private const int PHPCBF_VIOLATIONS_FIXED_EXIT_CODE = 1;
    private const int PHPCBF_NO_VIOLATIONS_EXIT_CODE = 0;
    private const int PHPCBF_VIOLATIONS_FOUND_EXIT_CODE = 2;

    protected function configure(): void
    {
        $this->configureCommonOptions();
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Skip confirmation and apply fixes automatically.');
        $this->addOption('dry-run', 'd', InputOption::VALUE_NONE, 'Show what would be fixed without applying changes.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $realpath = $this->validatePath($input, $io);

        if ($realpath === false) {
            return Command::FAILURE;
        }

        $io->title('Sentinel AI Auto-Fix');
        $io->section('Auto-fixing: ' . $realpath);

        // Get options
        $options = $this->getCommonOptions($input);
        /** @var bool $force */
        $force = $input->getOption('force');
        /** @var bool $dryRun */
        $dryRun = $input->getOption('dry-run');

        // Show what will be done
        $mode = $dryRun ? 'Dry Run (no changes)' : 'Apply Fixes';
        $this->displayConfiguration($io, $realpath, $options, $mode);

        // Check if PHPCBF is available
        $phpcbfPath = $this->projectRoot . '/vendor/bin/phpcbf';
        if (!is_file($phpcbfPath) || !is_executable($phpcbfPath)) {
            $io->error('PHPCBF is not available. Please ensure squizlabs/php_codesniffer is installed.');
            $io->text('Install with: composer require --dev squizlabs/php_codesniffer');
            return Command::FAILURE;
        }

        // Build PHPCBF command
        /** @var string $standard */
        $standard = $options['standard'];
        $commandArgs = [
            $phpcbfPath,
            '--standard=' . $standard,
            '--report=json',
        ];

        // Add ignore patterns if specified
        if ($options['ignore'] !== null) {
            /** @var string $ignoreString */
            $ignoreString = $options['ignore'];
            $ignorePatterns = explode(',', $ignoreString);
            foreach ($ignorePatterns as $pattern) {
                $commandArgs[] = '--ignore=' . trim($pattern);
            }
        }

        // For dry-run, we'll use phpcs instead of phpcbf to show what would be fixed
        if ($dryRun) {
            $commandArgs[0] = str_replace('phpcbf', 'phpcs', $commandArgs[0]);
        }

        // Add the path to analyze
        $commandArgs[] = $realpath;

        // Show command that will be executed
        $io->comment('Command to be executed:');
        $io->text('  ' . implode(' ', $commandArgs));

        // Confirm with user unless --force is used
        if (!$force && !$dryRun) {
            $io->newLine();
            $io->warning('This will modify your source code files.');

            if (!$io->confirm('Do you want to proceed with auto-fixing?', false)) {
                $io->text('Auto-fix cancelled by user.');
                return Command::SUCCESS;
            }
        }

        // Execute PHPCBF
        $io->newLine();
        $io->comment('Running PHP_CodeSniffer Beautifier...');

        $process = new Process($commandArgs);
        /** @var int $timeout */
        $timeout = $options['timeout'];
        $process->setTimeout($timeout);

        try {
            $process->run();
        } catch (RuntimeException $e) {
            $io->error('PHPCBF process failed: ' . $e->getMessage());
            return Command::FAILURE;
        }

        // Display results
        $this->displayAutofixResults($io, $process, $dryRun);

        return Command::SUCCESS;
    }

    private function displayAutofixResults(SymfonyStyle $io, Process $process, bool $dryRun): void
    {
        $exitCode = $process->getExitCode();
        $output = $process->getOutput();
        $errorOutput = $process->getErrorOutput();

        // Check for process errors
        if (
            !$process->isSuccessful() && !in_array($exitCode, [
            self::PHPCBF_VIOLATIONS_FIXED_EXIT_CODE,
            self::PHPCBF_NO_VIOLATIONS_EXIT_CODE,
            self::PHPCBF_VIOLATIONS_FOUND_EXIT_CODE
            ])
        ) {
            $io->error('PHPCBF process failed with exit code: ' . (string) $exitCode);
            if (!empty($errorOutput)) {
                $io->text('Error output:');
                $io->text($errorOutput);
            }
            return;
        }

        // Parse JSON output
        $cleanJsonOutput = $this->extractFirstJsonObject($output);
        if (empty(trim($cleanJsonOutput))) {
            if ($dryRun) {
                $io->success('No code style issues found that need fixing.');
            } else {
                $io->success('No code style issues were fixed.');
            }
            return;
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($cleanJsonOutput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error('Failed to parse PHPCBF output: ' . json_last_error_msg());
            return;
        }

        if ($data === null || !$this->isValidPhpcbfOutput($data)) {
            $io->error('PHPCBF output was not in the expected format.');
            return;
        }

        // Display summary
        /** @var array<string, mixed> $data */
        /** @var array<string, mixed> $totals */
        $totals = $data['totals'];
        $fixedCount = (int) ($totals['fixed'] ?? 0);
        $errorCount = (int) ($totals['errors'] ?? 0);
        $warningCount = (int) ($totals['warnings'] ?? 0);

        if ($dryRun) {
            $io->writeln(
                sprintf(
                    'PHPCBF Results: Found %d errors and %d warnings that can be auto-fixed.',
                    $errorCount,
                    $warningCount
                )
            );
        } else {
            $io->writeln(
                sprintf(
                    'PHPCBF Results: Fixed %d issues (%d errors, %d warnings).',
                    $fixedCount,
                    $errorCount,
                    $warningCount
                )
            );
        }

        // Display detailed results if there are issues
        if ($errorCount > 0 || $warningCount > 0) {
            $io->newLine();
            $io->comment('Detailed Results:');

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

            if (!empty($rows)) {
                $io->table(['File', 'Line', 'Type', 'Message'], $rows);
            }
        }

        // Show summary message
        if ($dryRun) {
            if ($errorCount > 0 || $warningCount > 0) {
                $io->note('Run without --dry-run to apply these fixes.');
            } else {
                $io->success('Your code is already compliant with the selected standard.');
            }
        } else {
            if ($fixedCount > 0) {
                $io->success('Auto-fix completed successfully!');
                $io->text('Review the changes and test your code to ensure everything works correctly.');
            } else {
                $io->success('No issues were fixed. Your code may already be compliant.');
            }
        }
    }
    private function isValidPhpcbfOutput(array $data): bool
    {
        return isset($data['totals']) && is_array($data['totals']) && isset($data['files']);
    }
}
