<?php

declare(strict_types=1);

namespace Sentinel\Runner;

use Sentinel\Support\ToolExecutor;
use Symfony\Component\Process\Process;

class PhpStanRunner extends BaseRunner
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

        // Get executable path using ToolExecutor
        $phpstanPath = $this->toolExecutor->getExecutablePath('phpstan');
        $phpstanCommand = [PHP_BINARY, $phpstanPath];

        // Choose config using shared logic in BaseRunner
        $configPath = $this->resolveConfigPath(
            $targetProjectRoot,
            'phpstan.neon',
            'sentinel_phpstan_config',
            'PHPStan'
        );

        $this->validateConfigFile($configPath, 'PHPStan');

        // Build robust command
        $baseArgs = array_merge($phpstanCommand, [
            'analyse',
            '--configuration=' . $configPath,
            '--error-format=json',
            '--no-progress',
            '--no-interaction',
            '--memory-limit=256M',
            $absolutePath
        ]);

        // Critical: Pass target project root as working directory to Process
        $process = $this->createProcess($baseArgs, $timeout, $targetProjectRoot);
        $process->run();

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
