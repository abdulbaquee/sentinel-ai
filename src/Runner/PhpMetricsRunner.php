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
     * @return array{process: Process, reportPath: string}
     */
    public function run(string $path, int $timeout): array
    {
        $phpMetricsPath = $this->projectRoot . '/vendor/bin/phpmetrics';

        if (!is_file($phpMetricsPath) || !is_executable($phpMetricsPath)) {
            throw new RuntimeException("phpmetrics binary not found or not executable at path: {$phpMetricsPath}.");
        }

        // phpmetrics writes its JSON report to a file. We create a secure temporary directory for this.
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'phpmetrics-report-' . bin2hex(random_bytes(8));
        if (!mkdir($tempDir, 0700)) {
            $error = error_get_last();
            $errorMsg = $error ? $error['message'] : 'Unknown error';
            throw new RuntimeException("Unable to create temporary directory: {$errorMsg}");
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
            return ['process' => $process, 'reportPath' => $reportPath];
        } catch (RuntimeException $e) {
            // Clean up temporary file and directory on exception
            if (file_exists($reportPath)) {
                unlink($reportPath);
            }
            if (is_dir($tempDir)) {
                rmdir($tempDir);
            }
            throw $e;
        }
    }
}
