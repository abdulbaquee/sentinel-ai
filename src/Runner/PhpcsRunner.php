<?php

declare(strict_types=1);

namespace Sentinel\Runner;

use Sentinel\Support\ToolExecutor;
use Sentinel\Utils\IgnorePatternNormalizer;
use Sentinel\Utils\ProcessBuilder;
use Sentinel\Utils\ProjectRootResolver;
use Symfony\Component\Process\Process;

class PhpcsRunner extends BaseRunner
{
    private ToolExecutor $toolExecutor;

    public function __construct(string $projectRoot)
    {
        parent::__construct($projectRoot);
        $this->toolExecutor = new ToolExecutor();
    }

    public function run(string $path, string $standard, ?string $ignore, int $timeout): Process
    {
        // Convert relative paths to absolute paths first
        $absolutePath = realpath($path);
        if (!$absolutePath) {
            throw new \RuntimeException("Path not found: $path");
        }

        // Determine the target project root (where the code being analyzed is located)
        $targetProjectRoot = ProjectRootResolver::resolve($absolutePath);

        $phpcsPath = $this->toolExecutor->getExecutablePath('phpcs');
        $phpcsCommand = [PHP_BINARY, $phpcsPath];

        // Pass the target relative to the working directory. PHPCS applies
        // --ignore patterns to the path it receives, so passing an absolute
        // path under /var or /tmp can make broad defaults such as "var/*" or
        // "tmp/*" suppress the entire analysis.
        $analysisTarget = $this->makeRelativeToRoot($absolutePath, $targetProjectRoot);

        // Build robust command following ChatGPT's approach
        $baseArgs = array_merge($phpcsCommand, [
            '--standard=' . $standard,
            '--report=json',
            '--no-colors',
            '--no-cache',                      // Disable PHPCS cache to avoid issues
            $analysisTarget                    // Relative target path
        ]);

        // Enhanced ignore pattern handling
        $ignorePatterns = $this->buildIgnorePatterns($ignore, $targetProjectRoot);
        if (!empty($ignorePatterns)) {
            $baseArgs[] = '--ignore=' . $ignorePatterns;
        }

        // Critical: Pass target project root as working directory to Process
        // This ensures PHPCS can find coding standards and configs relative to the project
        $process = $this->createProcess($baseArgs, $timeout, $targetProjectRoot);
        ProcessBuilder::run($process);

        return $process;
    }

    /**
     * Make a path relative to the target project root when possible.
     */
    private function makeRelativeToRoot(string $path, string $projectRoot): string
    {
        $normalizedRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $normalizedPath = str_replace('\\', '/', $path);

        if ($normalizedPath === $normalizedRoot) {
            return '.';
        }

        if (str_starts_with($normalizedPath, $normalizedRoot . '/')) {
            $relative = substr($normalizedPath, strlen($normalizedRoot) + 1);
            return $relative !== '' ? $relative : '.';
        }

        return $path;
    }

    /**
     * Build comprehensive ignore patterns to exclude vendor and other large directories
     */
    private function buildIgnorePatterns(?string $userIgnore, string $projectRoot): string
    {
        $root = rtrim(str_replace('\\', '/', $projectRoot), '/');

        // Anchor every pattern to the analyzed project. PHPCS applies ignore
        // patterns to absolute paths, so an unanchored "var/*" or "tmp/*"
        // would suppress projects living under /var or /tmp.
        $defaultPatterns = array_map(
            static fn (string $pattern): string => $root . '/' . $pattern,
            [
                'vendor/*',
                'var/*',
                'node_modules/*',
                '.git/*',
                'storage/*',
                'cache/*',
                'tmp/*',
                'temp/*',
                'build/*',
                'dist/*',
                'coverage/*',
                '.phpunit.cache/*',
            ]
        );

        $patterns = $defaultPatterns;

        // Add user-specified ignore patterns, also anchored to the project
        // root unless the user supplied an absolute pattern.
        if ($userIgnore !== null && $userIgnore !== '') {
            foreach (array_map('trim', explode(',', $userIgnore)) as $pattern) {
                if ($pattern === '') {
                    continue;
                }

                $patterns[] = IgnorePatternNormalizer::absoluteForRoot($pattern, $root);
            }
        }

        // Remove duplicates and empty patterns
        $patterns = array_filter(array_unique($patterns));

        return implode(',', $patterns);
    }
}
