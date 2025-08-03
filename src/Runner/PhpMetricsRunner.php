<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;
use Sentinel\Utils\TempFileCleanupTrait;

class PhpMetricsRunner
{
    use TempFileCleanupTrait;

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

        if (!is_file($phpMetricsPath)) {
            throw new RuntimeException("phpmetrics binary not found at path: {$phpMetricsPath}.");
        }
        if (!is_executable($phpMetricsPath)) {
            throw new RuntimeException("phpmetrics binary is not executable at path: {$phpMetricsPath}.");
        }

        // phpmetrics writes its JSON report to a file. We create a secure temporary directory for this.
        $tempDir = $this->createSecureTempDirectory('phpmetrics-report');
        $reportPath = $tempDir . DIRECTORY_SEPARATOR . 'report.json';

        $processArgs = [
            $phpMetricsPath,
            '--report-json=' . $reportPath,
            '--no-ansi', // Ensure clean output for easier debugging if needed
        ];

        // For project-wide analysis, analyze only source directories
        if ($path === '.' || $path === $this->projectRoot) {
            $processArgs[] = 'src';
        } else {
            $processArgs[] = $path;
        }

        $process = new Process($processArgs);
        $process->setTimeout($timeout);

        try {
            $process->run();
            return ['process' => $process, 'reportPath' => $reportPath, 'tempDir' => $tempDir];
        } catch (RuntimeException $e) {
            // Clean up temporary directory on exception
            $this->cleanupTempDirectory($tempDir, null);
            throw $e;
        }
    }
}
