<?php

namespace Sentinel\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'analyze',
    description: 'Analyzes a given directory for code quality issues.',
)]
class AnalyzeCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::REQUIRED, 'The path to the directory or file to analyze.');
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

        $process = new Process([
            './vendor/bin/phpcs',
            $realpath,
            '--report=json',
            '--standard=PSR12'
        ]);

        $io->comment('Running PHP_CodeSniffer...');
        $process->run();

        // --- START OF IMPROVED LOGIC ---
        // We get the output regardless of whether the process was "successful".
        // This is because phpcs returns a non-zero exit code when it finds errors,
        // which the Process component sees as a failure.
        $jsonOutput = $process->getOutput();
        $data = json_decode($jsonOutput, true);

        // Check if we got valid JSON. If not, then the process truly failed.
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error('PHP_CodeSniffer failed to run or produced invalid output.');
            $io->text($process->getErrorOutput());
            return Command::FAILURE;
        }
        // --- END OF IMPROVED LOGIC ---

        $io->writeln('PHP_CodeSniffer Results:');
        $totals = $data['totals'];
        $io->writeln(sprintf('Found %d errors and %d warnings.', $totals['errors'], $totals['warnings']));

        // We will add a detailed table of issues here in the next step.

        $io->success('Analysis complete!');

        return Command::SUCCESS;
    }
}
