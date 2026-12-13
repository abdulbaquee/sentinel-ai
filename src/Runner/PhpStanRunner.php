<?php

declare(strict_types=1);

namespace Sentinel\Runner;

use Sentinel\Support\ToolExecutor;
use Sentinel\Support\PhpStanConfigGenerator;
use Sentinel\Utils\ProcessBuilder;
use Sentinel\Utils\ProjectRootResolver;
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
        $targetProjectRoot = ProjectRootResolver::resolve($absolutePath);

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
            $projectConfig = $targetProjectRoot . '/phpstan.neon';
            $configPath = is_file($projectConfig) ? $projectConfig : $this->toolExecutor->getPhpStanConfig();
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

        if (isset($configResult) && !$configResult['fallback']) {
            $baseArgs[] = '--autoload-file=' . $this->toolExecutor->getPhpStanExtensionAutoloader($targetProjectRoot);
        }

        // Critical: Pass target project root as working directory to Process
        $process = $this->createProcess($baseArgs, $timeout, $targetProjectRoot);

        // Set the working directory to the target project root for framework extensions
        $temp = $this->toolExecutor->getTempDir();
        $process->setEnv(['TMPDIR' => $temp, 'TMP' => $temp, 'TEMP' => $temp]);
        try {
            ProcessBuilder::run($process);
        } finally {
            $this->toolExecutor->cleanup();
        }

        return $process;
    }

    /**
     * Generate framework-specific PHPStan configuration
     */
    private function generateFrameworkConfig(string $framework, string $targetProjectRoot): array
    {
        $configGenerator = new PhpStanConfigGenerator();

        $tempDir = $this->toolExecutor->getTempDir();

        $result = $configGenerator->generate($framework, $tempDir, $targetProjectRoot, $this->toolExecutor);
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
