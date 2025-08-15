<?php

namespace Sentinel\Runner;

use Sentinel\Utils\PharAwareTrait;
use Symfony\Component\Process\Process;

class PsalmRunner extends BaseRunner
{
    use PharAwareTrait;

    public function __construct(string $projectRoot)
    {
        parent::__construct($projectRoot);
    }

    public function run(string $path, int $timeout): Process
    {
        $psalmPath = $this->resolveBinaryPath($this->projectRoot, 'vendor/bin/psalm');
        $configPath = $this->resolveConfigPath($this->projectRoot, 'config/psalm.xml');

        $this->validateBinary($psalmPath, 'Psalm');
        $this->validateConfigFile($configPath, 'Psalm');

        // Extract config file if it's inside PHAR (for temp binary execution)
        $actualConfigPath = $this->extractConfigIfNeeded($configPath);

        $baseArgs = [
            '--no-progress',
            '--no-cache',
            '--config=' . $actualConfigPath
        ];

        // Add analysis paths
        $this->addAnalysisPathsToArgs($baseArgs, $path);

        // Build process arguments handling PHAR binaries
        $processArgs = $this->buildProcessArgs($psalmPath, $baseArgs);

        $process = $this->createProcess($processArgs, $timeout);
        $process->setWorkingDirectory($this->projectRoot);
        $process->run();

        return $process;
    }
}
