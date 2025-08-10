<?php

namespace Sentinel\Runner;

use Symfony\Component\Process\Process;

class PhpMetricsRunner extends BaseRunner
{
    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    public function run(string $path, int $timeout): Process
    {
        $phpmetricsPath = $this->projectRoot . '/vendor/bin/phpmetrics';

        $this->validateBinary($phpmetricsPath, 'PhpMetrics');

        $processArgs = [
            $phpmetricsPath
        ];

        // Add analysis paths
        $this->addAnalysisPathsToArgs($processArgs, $path);

        $process = $this->createProcess($processArgs, $timeout);
        $process->setWorkingDirectory($this->projectRoot);
        $process->run();

        return $process;
    }
}
