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
        $configPath = $this->projectRoot . '/psalm.xml';

        if (!is_file($psalmPath) || !is_executable($psalmPath)) {
            throw new RuntimeException(
                "Psalm binary not found or not executable at path: {$psalmPath}. "
                . 'Please ensure dependencies are installed: composer install'
            );
        }

        if (!is_file($configPath)) {
            throw new RuntimeException(
                "Psalm configuration file not found at path: {$configPath}. "
                . 'Please ensure psalm.xml exists in the project root.'
            );
        }

        $processArgs = [
            $psalmPath,
            '--output-format=json',
            '--no-progress',
            '--no-cache',
            '--config=' . $configPath
        ];

        // For project-wide analysis, use specific directories instead of root
        if ($path === '.' || $path === $this->projectRoot) {
            $processArgs[] = 'src';
            if (is_dir($this->projectRoot . '/bin')) {
                $processArgs[] = 'bin';
            }
        } else {
            $processArgs[] = $path;
        }

        $process = new Process($processArgs);
        $process->setTimeout($timeout);
        $process->run();

        return $process;
    }
}
