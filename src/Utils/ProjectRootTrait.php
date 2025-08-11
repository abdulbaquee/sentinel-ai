<?php

namespace Sentinel\Utils;

use RuntimeException;

/**
 * Trait containing common project root functionality
 * This helps reduce code duplication in classes that need project root access
 */
trait ProjectRootTrait
{
    /** @var string */
    protected string $projectRoot;

    /**
     * Initialize project root
     */
    protected function initializeProjectRoot(string $projectRoot): void
    {
        $this->projectRoot = $projectRoot;
    }

    /**
     * Find the project root directory by looking for composer.json
     */
    protected function findProjectRoot(): string
    {
        $currentDir = getcwd();
        if ($currentDir === false) {
            throw new RuntimeException('Unable to determine the current working directory.');
        }

        // Look for composer.json to find project root
        $dir = $currentDir;
        while ($dir !== dirname($dir)) {
            if (is_file($dir . '/composer.json')) {
                return $dir;
            }
            $dir = dirname($dir);
        }

        // Fallback to current directory
        return $currentDir;
    }
}
