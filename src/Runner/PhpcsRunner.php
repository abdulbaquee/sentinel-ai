<?php

namespace Sentinel\Runner;

use Symfony\Component\Process\Process;

class PhpcsRunner
{
    private string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    public function run(string $path, string $standard, ?string $ignore, int $timeout): Process
    {
        $phpcsPath = $this->projectRoot . '/vendor/bin/phpcs';

        if (!is_file($phpcsPath) || !is_executable($phpcsPath)) {
            // In a real application, you might throw a custom exception here.
            // For now, we can let the command handle the error message.
            // This check is more for robustness.
            throw new \RuntimeException("PHP_CodeSniffer binary not found or not executable at path: {$phpcsPath}. Please ensure dependencies are installed: composer install");
        }

        $processArgs = [
            $phpcsPath,
            $path,
            '--report=json',
            '--no-colors',
            '--standard=' . $standard
        ];

        if (!empty($ignore)) {
            $processArgs[] = '--ignore=' . $ignore;
        }

        $process = new Process($processArgs);
        $process->setTimeout($timeout);
        $process->run();

        return $process;
    }
}
