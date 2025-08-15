<?php

namespace Sentinel\Runner;

use Sentinel\Utils\PharAwareTrait;
use Symfony\Component\Process\Process;

class PhpMetricsRunner extends BaseRunner
{
    use PharAwareTrait;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    public function run(string $path, int $timeout): Process
    {
        $phpmetricsPath = $this->resolveBinaryPath($this->projectRoot, 'vendor/bin/phpmetrics');

        $this->validateBinary($phpmetricsPath, 'PhpMetrics');

        $baseArgs = [];

        // Add analysis paths
        $this->addAnalysisPathsToArgs($baseArgs, $path);

        // Build process arguments handling PHAR binaries
        $processArgs = $this->buildProcessArgs($phpmetricsPath, $baseArgs);

        $process = $this->createProcess($processArgs, $timeout);
        $process->setWorkingDirectory($this->projectRoot);
        $process->run();

        return $process;
    }
}
