<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;

class PsalmRunner
{
    private string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    public function run(string $path, int $timeout): Process
    {
        $psalmPath = $this->projectRoot . '/vendor/bin/psalm';

        if (!is_file($psalmPath) || !is_executable($psalmPath)) {
            throw new RuntimeException("Psalm binary not found or not executable at path: {$psalmPath}.");
        }

        $processArgs = [
            $psalmPath,
            '--output-format=json',
            '--no-progress',
            '--no-cache',
            '--config=' . $this->projectRoot . '/psalm.xml',
            $path
        ];

        $process = new Process($processArgs);
        $process->setTimeout($timeout);
        $process->run();

        return $process;
    }
}
