<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;
use Sentinel\Utils\TempFileCleanupTrait;

class PhpMetricsRunner extends BaseRunner
{
    use TempFileCleanupTrait;

    /**
     * @return array{process: Process, reportPath: string, tempDir: string}
     */
    public function run(string $path, int $timeout): array
    {
        $phpMetricsPath = $this->projectRoot . '/vendor/bin/phpmetrics';
        $this->validateBinary($phpMetricsPath, 'PhpMetrics');

        // phpmetrics writes its JSON report to a file. We create a secure temporary directory for this.
        $tempDir = $this->createSecureTempDirectory('phpmetrics-report');
        $reportPath = $tempDir . DIRECTORY_SEPARATOR . 'report.json';

        $processArgs = [
            $phpMetricsPath,
            '--report-json=' . $reportPath,
            '--no-ansi', // Ensure clean output for easier debugging if needed
        ];

        // Add analysis paths
        $analysisPaths = $this->getAnalysisPath($path);
        foreach ($analysisPaths as $analysisPath) {
            $processArgs[] = $analysisPath;
        }

        $process = $this->createProcess($processArgs, $timeout);
        $process->setWorkingDirectory($this->projectRoot);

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
