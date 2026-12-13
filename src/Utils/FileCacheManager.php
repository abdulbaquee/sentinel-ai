<?php

namespace Sentinel\Utils;

use RuntimeException;
use Sentinel\Version;
use Symfony\Component\Finder\Finder;

class FileCacheManager
{
    /** @var string */
    private const CACHE_DIR = '.sentinel/cache';
    /** @var int */
    private const CACHE_VERSION = 3;
    private const TOOLS = ['phpcs', 'phpstan', 'phpmetrics', 'phpcpd'];

    private string $projectRoot;
    private string $cacheDir;
    public function __construct(string $projectRoot)
    {
        $this->projectRoot = realpath($projectRoot) ?: $projectRoot;
        $this->cacheDir = $this->projectRoot . DIRECTORY_SEPARATOR . self::CACHE_DIR;
        $this->ensureCacheDirectoryExists();
    }

    /**
     * Get cached analysis results for a specific tool and path
     *
     * @param array<string, mixed>|null $analysisOptions Options that affect the result; null ignores option matching
     * @return array<string, mixed>|null
     */
    public function getCachedResults(string $tool, string $path, ?array $analysisOptions = []): ?array
    {
        if (!$this->isCacheEnabled() || !in_array($tool, self::TOOLS, true)) {
            return null;
        }
        $target = $this->canonicalTarget($path);
        $file = $this->cacheDir . '/' . $this->generateCacheKey($tool, $target) . '.json';
        if (is_link($file) || !is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file, false, null, 0, 16777217);
        $data = is_string($raw) && strlen($raw) <= 16777216 ? json_decode($raw, true) : null;
        $identity = $this->getCurrentRulesHash($target, $tool, $analysisOptions ?? []);
        if (
            !is_array($data)
            || ($data['cache_version'] ?? null) !== self::CACHE_VERSION
            || ($data['tool'] ?? null) !== $tool
            || ($data['target'] ?? null) !== $target
            || $identity === null
            || ($data['rules_hash'] ?? null) !== $identity
            || ($analysisOptions !== null
                && ($data['options_hash'] ?? null) !== $this->getOptionsHash($analysisOptions))
            || !$this->validResult($tool, $data['results'] ?? null)
            || ($data['file_hashes'] ?? null) !== $this->getCurrentFileHashes($target)
        ) {
            return null;
        }

        return $data;
    }

    private function canonicalTarget(string $path): string
    {
        $absolute = str_starts_with($path, DIRECTORY_SEPARATOR)
            ? $path
            : $this->projectRoot . DIRECTORY_SEPARATOR . $path;
        return realpath($absolute) ?: $absolute;
    }

    private function validResult(string $tool, mixed $results): bool
    {
        if (!is_array($results) || ($results['status'] ?? null) !== AnalysisStatus::SUCCESS) {
            return false;
        }

        $count = static fn (mixed $value): bool => is_int($value) && $value >= 0;
        $findings = static function (mixed $rows, int $expected): bool {
            if (!is_array($rows) || !array_is_list($rows) || count($rows) !== $expected) {
                return false;
            }
            foreach ($rows as $row) {
                if (
                    !is_array($row) || !is_string($row['file'] ?? null) || !is_int($row['line'] ?? null)
                    || !is_string($row['message'] ?? null)
                ) {
                    return false;
                }
            }
            return true;
        };
        $duplicates = $results['duplicates'] ?? null;
        switch ($tool) {
            case 'phpcs':
                return $count($results['errors'] ?? null)
                    && $count($results['warnings'] ?? null)
                    && $findings($results['issues'] ?? null, $results['errors'] + $results['warnings']);
            case 'phpstan':
                return $count($results['issues'] ?? null)
                    && $findings($results['issueDetails'] ?? null, $results['issues']);
            case 'phpmetrics':
                $complexity = $results['complexity'] ?? null;
                return (is_int($complexity) || is_float($complexity)) && is_finite($complexity)
                    && $complexity >= 0 && $count($results['functions'] ?? null);
            case 'phpcpd':
                if (!is_array($duplicates) || !array_is_list($duplicates)) {
                    return false;
                }
                foreach ($duplicates as $duplicate) {
                    if (
                        !is_array($duplicate) || !is_string($duplicate['file1'] ?? null)
                        || !is_string($duplicate['file2'] ?? null) || !$count($duplicate['startLine1'] ?? null)
                        || !$count($duplicate['startLine2'] ?? null) || !$count($duplicate['lines'] ?? null)
                    ) {
                        return false;
                    }
                }
                return true;
            default:
                return false;
        }
    }

    /**
     * Get the cache directory path
     */
    public function getCacheDir(): string
    {
        return $this->cacheDir;
    }

    /**
     * Store analysis results in cache
     *
     * @param string $tool Tool name
     * @param string $path File path
     * @param array<string, mixed> $results Analysis results
     * @param array<string, mixed> $analysisOptions Options that affect the result
     */
    public function storeResults(string $tool, string $path, array $results, array $analysisOptions = []): void
    {
        if (!$this->isCacheEnabled() || !$this->validResult($tool, $results)) {
            return;
        }
        $target = $this->canonicalTarget($path);
        $identity = $this->getCurrentRulesHash($target, $tool, $analysisOptions);
        $hashes = $this->getCurrentFileHashes($target);
        if ($identity === null || $hashes === [] || in_array(false, $hashes, true)) {
            return;
        }
        $cacheKey = $this->generateCacheKey($tool, $target);
        $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . $cacheKey . '.json';

        $data = [
            'cache_version' => self::CACHE_VERSION,
            'tool' => $tool,
            'path' => $path,
            'target' => $target,
            'results' => $results,
            'timestamp' => time(),
            'options_hash' => $this->getOptionsHash($analysisOptions),
            'file_hashes' => $hashes,
            'rules_hash' => $identity
        ];

        $jsonData = json_encode($data, JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION);
        if ($jsonData === false) {
            throw new RuntimeException("Failed to encode data for cache file: {$cacheFile}");
        }

        $this->writeAtomically($cacheFile, $jsonData);
        $this->storeFileHashes($target, $hashes);
    }

    private function writeAtomically(string $path, string $content): void
    {
        $tmp = tempnam($this->cacheDir, '.sentinel-write-');
        if ($tmp === false || dirname($tmp) !== realpath($this->cacheDir)) {
            if (is_string($tmp)) {
                unlink($tmp);
            }
            throw new RuntimeException('Cannot reserve a cache staging file.');
        }
        try {
            if (!chmod($tmp, 0600) || file_put_contents($tmp, $content) !== strlen($content) || !rename($tmp, $path)) {
                throw new RuntimeException('Cannot replace Sentinel cache entry: ' . basename($path));
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    /**
     * Check if cache is valid for the given tool and path
     *
     * @param string $tool Tool name
     * @param string $path File path
     * @param array<string, mixed>|null $analysisOptions Options that affect the result; null ignores option matching
     * @return bool True if cache is valid
     */
    public function isCacheValid(string $tool, string $path, ?array $analysisOptions = []): bool
    {
        return $this->getCachedResults($tool, $path, $analysisOptions) !== null;
    }

    /**
     * Get files that need analysis (changed or new files)
     *
     * @param string $path File path to check
     * @return array<int, string> List of changed files
     */
    public function getChangedFiles(string $path): array
    {
        // Get cached file hashes from the dedicated file hashes storage
        $cachedHashes = $this->getCachedFileHashes($this->canonicalTarget($path));

        // If no cached hashes exist for this path, return empty array
        if (empty($cachedHashes)) {
            return [];
        }

        /** @var array<string, string> $currentHashes */
        $currentHashes = $this->getCurrentFileHashes($path);

        $changedFiles = [];

        foreach ($currentHashes as $file => $hash) {
            if (!isset($cachedHashes[$file]) || $cachedHashes[$file] !== $hash) {
                $changedFiles[] = $file;
            }
        }

        return array_unique($changedFiles);
    }

    /**
     * Clear all cache or specific tool cache
     */
    public function clearCache(?string $tool = null): void
    {
        if (!$this->isCacheEnabled() || ($tool !== null && !in_array($tool, self::TOOLS, true))) {
            return;
        }
        foreach (scandir($this->cacheDir) ?: [] as $entry) {
            if (
                !preg_match('/^v3-(phpcs|phpstan|phpmetrics|phpcpd)_[a-f0-9]{64}\\.json$/D', $entry, $matches)
                && !preg_match('/^v3-files_[a-f0-9]{64}\\.json$/D', $entry)
            ) {
                continue;
            }
            if ($tool !== null && ($matches[1] ?? null) !== $tool) {
                continue;
            }
            $file = $this->cacheDir . '/' . $entry;
            if (!is_link($file) && is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * Get cache statistics
     *
     * @return array<string, mixed> Cache statistics
     */
    public function getCacheStats(): array
    {
        $files = glob($this->cacheDir . '/v3-*.json');
        $totalFiles = $files !== false ? count($files) : 0;

        $totalSize = 0;
        if ($files !== false) {
            foreach ($files as $file) {
                $fileSize = filesize($file);
                if ($fileSize !== false) {
                    $totalSize += $fileSize;
                }
            }
        }

        return [
            'total_cache_files' => $totalFiles,
            'total_cache_size' => $totalSize,
            'cache_directory' => $this->cacheDir
        ];
    }

    /**
     * Generate a unique cache key for tool and path
     *
     * @param string $tool Tool name
     * @param string $path File path
     * @return string Cache key
     */
    private function generateCacheKey(string $tool, string $path): string
    {
        $pathHash = hash('sha256', $this->projectRoot . "\0" . $path);
        return "v3-{$tool}_{$pathHash}";
    }

    /**
     * Get current file hashes for the given path using Symfony Finder
     *
     * @param string $path File path
     * @return array<string, string> File hashes keyed by relative path
     */
    private function getCurrentFileHashes(string $path): array
    {
        $hashes = [];

        // Handle absolute paths
        $searchPath = $path;
        if (!str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $searchPath = $this->projectRoot . DIRECTORY_SEPARATOR . $path;
        }

        // If it's a single file, hash it directly
        if (is_file($searchPath)) {
            $relativePath = str_replace($this->projectRoot . DIRECTORY_SEPARATOR, '', $searchPath);
            $hash = hash_file('sha256', $searchPath);
            $hashes[$relativePath] = $hash;
            return $hashes;
        }

        // If it's a directory, scan it with Finder
        if (is_dir($searchPath)) {
            $finder = new Finder();
            $finder
                ->files()
                ->name('/\\.(php|inc|js|css)$/i')
                ->in($searchPath)
                ->exclude(['vendor', 'node_modules', '.git', '.sentinel'])
                ->ignoreDotFiles(true)
                ->ignoreVCS(true);

            foreach ($finder as $file) {
                $filePath = $file->getRealPath();

                if ($filePath !== false) {
                    $hash = hash_file('sha256', $filePath);
                    // Make the path relative to the project root, not the search directory
                    $projectRelativePath = str_replace($this->projectRoot . DIRECTORY_SEPARATOR, '', $filePath);
                    $hashes[$projectRelativePath] = $hash;
                }
            }
        }

        ksort($hashes);
        return $hashes;
    }

    /**
     * Get cached file hashes for the given path
     */
    private function getCachedFileHashes(string $path): array
    {
        $file = $this->cacheDir . '/' . $this->generateCacheKey('files', $path) . '.json';
        if (!$this->isCacheEnabled() || is_link($file) || !is_file($file)) {
            return [];
        }
        $raw = @file_get_contents($file, false, null, 0, 16777217);
        $hashes = is_string($raw) && strlen($raw) <= 16777216 ? json_decode($raw, true) : null;
        return is_array($hashes) ? $hashes : [];
    }

    private function storeFileHashes(string $path, array $fileHashes): void
    {
        $file = $this->cacheDir . '/' . $this->generateCacheKey('files', $path) . '.json';
        $this->writeAtomically($file, json_encode($fileHashes, JSON_THROW_ON_ERROR));
    }

    /**
     * Get a stable hash of every option that can change analyzer output.
     *
     * @param array<string, mixed> $analysisOptions
     */
    private function getOptionsHash(array $analysisOptions): string
    {
        $this->sortRecursively($analysisOptions);

        $encoded = json_encode($analysisOptions, JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            $encoded = serialize($analysisOptions);
        }

        return hash('sha256', $encoded);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function sortRecursively(array &$values): void
    {
        ksort($values);

        foreach ($values as &$value) {
            if (is_array($value)) {
                $this->sortRecursively($value);
            }
        }
    }

    /**
     * Get a hash of configuration and dependency inputs relevant to analysis.
     *
     * Both Sentinel's runtime configuration and the analyzed project's
     * configuration/dependency lock are included.
     */
    private function getCurrentRulesHash(string $path, string $tool, array $options): ?string
    {
        $rulesFiles = [
            'config/phpcs.xml',
            'config/phpcs.xml.dist',
            'config/phpstan.neon',
            'config/phpstan.neon.dist',
            'config/phpunit.xml',
            'config/phpunit.xml.dist',
            'composer.json',
            'composer.lock',
        ];

        $targetRoot = $this->findTargetProjectRoot($path);
        if (
            $tool === 'phpstan' && (
            isset($options['framework']) || is_dir($targetRoot . '/vendor') || is_file($targetRoot . '/phpstan.neon')
            )
        ) {
            return null;
        }
        if (
            $tool === 'phpcs' && isset($options['standard']) && !in_array(
                $options['standard'],
                ['MySource', 'PEAR', 'PSR1', 'PSR2', 'PSR12', 'Squiz', 'Zend'],
                true
            )
        ) {
            return null;
        }

        $installation = dirname(__DIR__, 2);
        $runtimeFiles = ['composer.lock', 'vendor/composer/installed.json'];
        $rulesContent = implode("\0", [Version::VERSION, PHP_VERSION, PHP_BINARY, PHP_OS_FAMILY, php_uname('m')]);
        $archive = \Phar::running(false);
        if ($archive !== '') {
            $digest = hash_file('sha256', $archive);
            if ($digest === false) {
                return null;
            }
            $rulesContent .= $digest;
        }
        foreach ($runtimeFiles as $runtimeFile) {
            $candidate = $installation . '/' . $runtimeFile;
            if (is_file($candidate)) {
                $digest = hash_file('sha256', $candidate);
                if ($digest === false) {
                    return null;
                }
                $rulesContent .= $digest;
            }
        }

        $roots = array_unique([$this->projectRoot, $targetRoot]);
        foreach ($roots as $root) {
            foreach ($rulesFiles as $file) {
                $filePath = $root . DIRECTORY_SEPARATOR . $file;
                if (!is_file($filePath)) {
                    continue;
                }

                $fileContent = file_get_contents($filePath);
                if ($fileContent === false) {
                    return null;
                }
                $rulesContent .= $filePath . "\0" . $fileContent . "\0";
            }

            // Common project-level analyzer configuration locations.
            $projectConfigs = [
                'phpcs.xml',
                'phpcs.xml.dist',
                '.phpcs.xml',
                '.phpcs.xml.dist',
                'phpstan.neon',
                'phpstan.neon.dist',
                'phpstan.dist.neon',
            ];
            foreach ($projectConfigs as $file) {
                $filePath = $root . DIRECTORY_SEPARATOR . $file;
                if (!is_file($filePath)) {
                    continue;
                }

                $fileContent = file_get_contents($filePath);
                if ($fileContent === false) {
                    return null;
                }
                $rulesContent .= $filePath . "\0" . $fileContent . "\0";
            }
        }

        return hash('sha256', $rulesContent);
    }

    /**
     * Resolve the analyzed project's root for configuration invalidation.
     */
    private function findTargetProjectRoot(string $path): string
    {
        $searchPath = str_starts_with($path, DIRECTORY_SEPARATOR)
            ? $path
            : $this->projectRoot . DIRECTORY_SEPARATOR . $path;

        $dir = is_dir($searchPath) ? $searchPath : dirname($searchPath);

        while ($dir !== dirname($dir)) {
            if (is_file($dir . DIRECTORY_SEPARATOR . 'composer.json')) {
                return $dir;
            }
            $dir = dirname($dir);
        }

        if (str_starts_with($searchPath, $this->projectRoot . DIRECTORY_SEPARATOR)) {
            return $this->projectRoot;
        }

        return is_dir($searchPath) ? $searchPath : dirname($searchPath);
    }

    /**
     * Ensure cache directory exists
     */
    private function ensureCacheDirectoryExists(): void
    {
        if (is_link(dirname($this->cacheDir)) || is_link($this->cacheDir)) {
            throw new RuntimeException('Sentinel cache directories must not be symlinks.');
        }
        if (!is_dir($this->cacheDir)) {
            if (!mkdir($this->cacheDir, 0700, true)) {
                throw new RuntimeException("Failed to create cache directory: {$this->cacheDir}");
            }
        }
    }

    /**
     * Check if cache is enabled and directory is writable
     */
    public function isCacheEnabled(): bool
    {
        return !is_link(dirname($this->cacheDir)) && !is_link($this->cacheDir)
            && is_dir($this->cacheDir) && is_writable($this->cacheDir);
    }
}
