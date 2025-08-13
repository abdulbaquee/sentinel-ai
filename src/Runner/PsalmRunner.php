<?php

namespace Sentinel\Runner;

use Symfony\Component\Process\Process;

class PsalmRunner extends BaseRunner
{
    // Property inherited from ProjectRootTrait via BaseRunner
    protected string $projectRoot;

    public function __construct(string $projectRoot)
    {
        parent::__construct($projectRoot);
    }

    public function run(string $path, int $timeout): Process
    {
        $psalmPath = $this->projectRoot . '/vendor/bin/psalm';
        $configPath = $this->projectRoot . '/psalm.xml';

        $this->validateBinary($psalmPath, 'Psalm');
        $this->validateConfigFile($configPath, 'Psalm');

        $processArgs = [
            $psalmPath,
            '--no-progress',
            '--no-cache',
            '--config=' . $configPath
        ];

        // Add analysis paths
        $this->addAnalysisPathsToArgs($processArgs, $path);

        $process = $this->createProcess($processArgs, $timeout);
        $process->setWorkingDirectory($this->projectRoot);
        $process->run();

        return $process;
    }
}
