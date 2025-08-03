<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;

class PhpMetricsRunner
{
    private string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    /**
     * @return array{process: Process, reportPath: string, tempDir: string}
     */
    public function run(string $path, int $timeout): array
    {
        $phpMetricsPath = $this->projectRoot . '/vendor/bin/phpmetrics';

        if (!is_file($phpMetricsPath) || !is_executable($phpMetricsPath)) {
            throw new RuntimeException("phpmetrics binary not found or not executable at path: {$phpMetricsPath}.");
        }

        // phpmetrics writes its JSON report to a file. We create a secure temporary directory for this.
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpmetrics-report-' . bin2hex(random_bytes(16));
        if (!mkdir($tempDir, 0700)) {
            throw new RuntimeException('Unable to create temporary directory.');
        }
        $reportPath = $tempDir . DIRECTORY_SEPARATOR . 'report.json';

        $processArgs = [
            $phpMetricsPath,
            '--report-json=' . $reportPath,
            '--no-ansi', // Ensure clean output for easier debugging if needed
            $path,
        ];

        $process = new Process($processArgs);
        $process->setTimeout($timeout);

        try {
            $process->run();
            return ['process' => $process, 'reportPath' => $reportPath, 'tempDir' => $tempDir];
        } catch (RuntimeException $e) {
            // Clean up temporary directory on exception
            $this->cleanupTempDirectory($tempDir);
            throw $e;
        }
    }

    /**
     * Clean up temporary directory and all its contents.
     */
    private function cleanupTempDirectory(string $tempDir): void
    {
        if (!is_dir($tempDir)) {
            return;
        }

        // Remove all files in the directory
        $files = glob($tempDir . DIRECTORY_SEPARATOR . '*');
        if ($files === false) {
            // Could not read directory contents; nothing to clean up
            return;
        }
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        // Remove the directory itself
        rmdir($tempDir);
    }
}
