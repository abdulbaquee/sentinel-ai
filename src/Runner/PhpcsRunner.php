<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;

class PhpcsRunner extends BaseRunner
{
    public function run(string $path, string $standard, ?string $ignore, int $timeout): Process
    {
        $phpcsPath = $this->projectRoot . '/vendor/bin/phpcs';
        $this->validateBinary($phpcsPath, 'PHP_CodeSniffer');

        $processArgs = [
            $phpcsPath,
            '--report=json',
            '--no-colors'
        ];

        // Use configuration file for project-wide analysis, otherwise use standard
        if ($path === '.' || $path === $this->projectRoot) {
            $configFile = $this->projectRoot . '/phpcs.xml';
            if (is_file($configFile)) {
                $processArgs[] = '--standard=' . $configFile;
            } else {
                $processArgs[] = '--standard=' . $standard;
            }
        } else {
            $processArgs[] = '--standard=' . $standard;
        }

        $processArgs[] = $path;

        if ($ignore !== null && $ignore !== '') {
            $processArgs[] = '--ignore=' . $ignore;
        }

        $process = $this->createProcess($processArgs, $timeout);
        $process->run();

        return $process;
    }
}
