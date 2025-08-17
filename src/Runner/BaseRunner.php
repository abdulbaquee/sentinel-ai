<?php

namespace Sentinel\Runner;

use Symfony\Component\Process\Process;
use Sentinel\Utils\ProcessBuilder;
use Sentinel\Utils\ProjectRootTrait;

abstract class BaseRunner
{
    use ProjectRootTrait;

    public function __construct(string $projectRoot)
    {
        $this->initializeProjectRoot($projectRoot);
    }

    /**
     * Check if a binary exists and is executable
     */
    protected function validateBinary(string $binaryPath, string $toolName): void
    {
        ProcessBuilder::validateBinary($binaryPath, $toolName);
    }

    /**
     * Check if a configuration file exists
     */
    protected function validateConfigFile(string $configPath, string $toolName): void
    {
        ProcessBuilder::validateConfigFile($configPath, $toolName);
    }

    /**
     * Create a Process instance with common configuration
     *
     * @param array<string> $args             Command arguments
     * @param int           $timeout          Process timeout
     * @param string|null   $workingDirectory Working directory
     *
     * @return Process
     */
    protected function createProcess(
        array $args,
        int $timeout,
        ?string $workingDirectory = null
    ): Process {
        return ProcessBuilder::buildProcess($args, $timeout, $workingDirectory);
    }

    /**
     * Determine the analysis path for project-wide analysis
     *
     * @param string $path The path to analyze
     *
     * @return list<string>
     */
    protected function getAnalysisPath(string $path): array
    {
        // If it's a file, return it directly
        if (is_file($path)) {
            return [$path];
        }

        // If it's the project root, analyze src and bin directories
        if ($path === '.' || $path === $this->projectRoot) {
            $paths = ['src'];
            // Only include bin directory if it contains PHP files
            $phpFiles = glob($this->projectRoot . '/bin/*.php');
            $hasBinDir = is_dir($this->projectRoot . '/bin');
            if ($hasBinDir && $phpFiles !== false && !empty($phpFiles)) {
                $paths[] = 'bin';
            }
            return $paths;
        }

        // For directories, return the path as is
        return [$path];
    }

    /**
     * Add analysis paths to process arguments
     *
     * @param array<string> $processArgs Process arguments (passed by reference)
     * @param string        $path        The path to analyze
     *
     * @return void
     */
    protected function addAnalysisPathsToArgs(
        array &$processArgs,
        string $path
    ): void {
        $analysisPaths = $this->getAnalysisPath($path);
        foreach ($analysisPaths as $analysisPath) {
            $processArgs[] = $analysisPath;
        }
    }

    /**
     * Resolve configuration file path with fallback logic
     *
     * @param string $targetProjectRoot The project root being analyzed
     * @param string $configFileName    The config file name (e.g., 'phpstan.neon')
     * @param string $pharGlobalKey     The global key for PHAR extracted config
     * @param string $toolName          The tool name for error messages
     *
     * @return string The resolved config file path
     */
    protected function resolveConfigPath(
        string $targetProjectRoot,
        string $configFileName,
        string $pharGlobalKey,
        string $toolName
    ): string {
        if (\Phar::running()) {
            // When running from PHAR, use the extracted config if available
            $configPath = $GLOBALS[$pharGlobalKey] ?? null;
            if (!$configPath || !file_exists($configPath)) {
                throw new \RuntimeException(
                    "{$toolName} config not available in PHAR mode"
                );
            }
        } else {
            // Regular execution - look for config in target project first,
            // then fallback to our config
            $targetConfig = $targetProjectRoot . '/' . $configFileName;
            if (file_exists($targetConfig)) {
                $configPath = $targetConfig;
            } else {
                $configPath = dirname(__DIR__, 2) . '/config/' . $configFileName;
            }
        }

        return $configPath;
    }
}
