<?php

declare(strict_types=1);

namespace Sentinel\Runner;

use Sentinel\Support\ToolExecutor;
use Sentinel\Utils\ProcessBuilder;
use Symfony\Component\Process\Process;

class PhpMetricsRunner extends BaseRunner
{
    private ToolExecutor $toolExecutor;

    public function __construct(string $projectRoot)
    {
        parent::__construct($projectRoot);
        $this->toolExecutor = new ToolExecutor();
    }

    public function run(string $path, int $timeout): Process
    {
        // Convert relative paths to absolute paths first
        $absolutePath = realpath($path);
        if (!$absolutePath) {
            throw new \RuntimeException("Path not found: $path");
        }

        // Determine the target project root (where the code being analyzed is located)
        $targetProjectRoot = $this->findTargetProjectRoot($absolutePath);

        $phpmetricsPath = $this->toolExecutor->getExecutablePath('phpmetrics');
        $phpmetricsCommand = [PHP_BINARY, $phpmetricsPath];

        $reportDir = $this->toolExecutor->getTempDir() . '/report';

        // Build robust command following ChatGPT's approach
        $baseArgs = array_merge($phpmetricsCommand, [
            '--report-html=' . $reportDir,
            $absolutePath                      // Always pass absolute target path
        ]);

        // Critical: Pass target project root as working directory to Process
        // This ensures PhpMetrics can find dependencies and analyze correctly
        $process = $this->createProcess($baseArgs, $timeout, $targetProjectRoot);
        ProcessBuilder::run($process);

        return $process;
    }

    /**
     * Find the project root of the target being analyzed
     */
    private function findTargetProjectRoot(string $path): string
    {
        // If it's a file, use its directory
        if (is_file($path)) {
            $dir = dirname($path);
        } else {
            $dir = $path;
        }

        // Look for composer.json to find the actual project root
        while ($dir !== dirname($dir)) {
            if (is_file($dir . '/composer.json')) {
                return $dir;
            }
            $dir = dirname($dir);
        }

        // Fallback to the directory containing the path
        return is_file($path) ? dirname($path) : $path;
    }
}
