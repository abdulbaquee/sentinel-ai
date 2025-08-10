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
     */
    protected function createProcess(array $args, int $timeout): Process
    {
        return ProcessBuilder::buildProcess($args, $timeout);
    }

    /**
     * Determine the analysis path for project-wide analysis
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
            if (is_dir($this->projectRoot . '/bin') && $phpFiles !== false && !empty($phpFiles)) {
                $paths[] = 'bin';
            }
            return $paths;
        }

        // For directories, return the path as is
        return [$path];
    }

    /**
     * Add analysis paths to process arguments
     */
    protected function addAnalysisPathsToArgs(array &$processArgs, string $path): void
    {
        $analysisPaths = $this->getAnalysisPath($path);
        foreach ($analysisPaths as $analysisPath) {
            $processArgs[] = $analysisPath;
        }
    }
}
