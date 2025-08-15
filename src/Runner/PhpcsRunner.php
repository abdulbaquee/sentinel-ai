<?php

namespace Sentinel\Runner;

use Sentinel\Utils\PharAwareTrait;
use Symfony\Component\Process\Process;

class PhpcsRunner extends BaseRunner
{
    use PharAwareTrait;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    public function run(string $path, string $standard, ?string $ignore, int $timeout): Process
    {
        $phpcsPath = $this->resolveBinaryPath($this->projectRoot, 'vendor/bin/phpcs');

        $this->validateBinary($phpcsPath, 'PHP_CodeSniffer');

        $processArgs = [
            $phpcsPath,
            '--standard=' . $standard,
            '--report=json',
            '--no-colors'
        ];

        // Add analysis paths
        $this->addAnalysisPathsToArgs($processArgs, $path);

        if ($ignore !== null && $ignore !== '') {
            $processArgs[] = '--ignore=' . $ignore;
        }

        $process = $this->createProcess($processArgs, $timeout);
        $process->setWorkingDirectory($this->projectRoot);
        $process->run();

        return $process;
    }
}
