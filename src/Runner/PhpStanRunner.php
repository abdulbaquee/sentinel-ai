<?php

declare(strict_types=1);

namespace Sentinel\Runner;

use Sentinel\Support\ToolExecutor;
use Sentinel\Support\PhpStanConfigGenerator;
use Symfony\Component\Process\Process;

class PhpStanRunner extends BaseRunner
{
    private ToolExecutor $toolExecutor;
    private ?string $lastWarning = null;

    public function __construct(string $projectRoot)
    {
        parent::__construct($projectRoot);
        $this->toolExecutor = new ToolExecutor();
    }

    public function run(string $path, int $timeout, ?string $framework = null): Process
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

        // If framework is specified, generate framework-specific config
        if ($framework !== null) {
            $configResult = $this->generateFrameworkConfig($framework, $targetProjectRoot);
            $configPath = $configResult['configPath'];

            // Display warning if framework analysis is falling back to standard
            if ($configResult['warning'] !== null) {
                // We'll need to pass this warning to the calling code
                // For now, we'll store it in a property that can be accessed
                $this->lastWarning = $configResult['warning'];
            }
        } else {
            // Choose config using shared logic in BaseRunner
            $configPath = $this->resolveConfigPath(
                $targetProjectRoot,
                'phpstan.neon',
                'sentinel_phpstan_config',
                'PHPStan'
            );
        }

        $this->validateConfigFile($configPath, 'PHPStan');

        // Build robust command
        $baseArgs = array_merge($phpstanCommand, [
            'analyse',
            '--configuration=' . $configPath,
            '--error-format=json',
            '--no-progress',
            '--no-interaction',
            '--memory-limit=2G',
            $absolutePath
        ]);

        // Critical: Pass target project root as working directory to Process
        $process = $this->createProcess($baseArgs, $timeout, $targetProjectRoot);

        // Set the working directory to the target project root for framework extensions
        $process->setWorkingDirectory($targetProjectRoot);
        $process->run();

        // Sanity check: Detect if PHPStan analyzed 0 files
        $output = $process->getOutput();
        if (preg_match('/No files analysed/i', $output) || preg_match('/0 files? analysed/i', $output)) {
            $this->lastWarning = "⚠️  PHPStan analyzed 0 files. This usually means config paths are wrong. " .
                                "Falling back to explicit directory analysis.";

            // Fallback: Analyze specific directories instead of whole project
            $fallbackArgs = array_merge($phpstanCommand, [
                'analyse',
                '--configuration=' . $configPath,
                '--error-format=json',
                '--no-progress',
                '--no-interaction',
                '--memory-limit=2G',
                $targetProjectRoot . '/app',
                $targetProjectRoot . '/config',
                $targetProjectRoot . '/routes',
                $targetProjectRoot . '/database'
            ]);

            $fallbackProcess = $this->createProcess($fallbackArgs, $timeout, $targetProjectRoot);
            $fallbackProcess->setWorkingDirectory($targetProjectRoot);
            $fallbackProcess->run();

            return $fallbackProcess;
        }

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

    /**
     * Generate framework-specific PHPStan configuration
     */
    private function generateFrameworkConfig(string $framework, string $targetProjectRoot): array
    {
        $configGenerator = new PhpStanConfigGenerator();

        // Create a temporary directory for the config file
        $tempDir = sys_get_temp_dir() . '/sentinel-framework-config-' . uniqid();
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $result = $configGenerator->generate($framework, $tempDir, $targetProjectRoot);
        if ($result['configPath'] === null) {
            throw new \RuntimeException($result['warning'] ?? "Unsupported framework: {$framework}");
        }

        return $result;
    }

    /**
     * Get the last warning message from framework configuration generation.
     */
    public function getLastWarning(): ?string
    {
        return $this->lastWarning;
    }
}
