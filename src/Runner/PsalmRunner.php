<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;

class PsalmRunner extends BaseRunner
{
    public function run(string $path, int $timeout): Process
    {
        $psalmPath = $this->projectRoot . '/vendor/bin/psalm';
        $configPath = $this->projectRoot . '/psalm.xml';

        $this->validateBinary($psalmPath, 'Psalm');
        $this->validateConfigFile($configPath, 'Psalm');

        $processArgs = [
            $psalmPath,
            '--output-format=json',
            '--no-progress',
            '--no-cache',
            '--config=' . $configPath
        ];

        // Add analysis paths
        $analysisPaths = $this->getAnalysisPath($path);
        foreach ($analysisPaths as $analysisPath) {
            $processArgs[] = $analysisPath;
        }

        $process = $this->createProcess($processArgs, $timeout);
        $process->run();

        return $process;
    }
}
