<?php

namespace Sentinel\Utils;

use RuntimeException;
use Symfony\Component\Finder\Finder;

class FileCacheManager
{
    /** @var string */
    private const CACHE_DIR = '.sentinel/cache';
    /** @var string */
    private const CACHE_METADATA_FILE = 'metadata.json';
    /** @var string */
    private const FILE_HASHES_FILE = 'file_ha    /**
     * Get cached file hashes for a path
     *
     * @param string $path File path
     * @return array<string, string> Cached file hashes
     */
    private function _getCachedFileHashes(string $path): array.json';
    /** @var string */
    private const RULES_HASH_FILE = 'rules_hash.json';

    private string $projectRoot;
    private string $cacheDir;
    private string $metadataFile;
    private string $fileHashesFile;
    private string $rulesHashFile;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
        $this->cacheDir = $projectRoot . DIRECTORY_SEPARATOR . self::CACHE_DIR;
        $this->metadataFile = $this->cacheDir . DIRECTORY_SEPARATOR . self::CACHE_METADATA_FILE;
        $this->fileHashesFile = $this->cacheDir . DIRECTORY_SEPARATOR . self::FILE_HASHES_FILE;
        $this->rulesHashFile = $this->cacheDir . DIRECTORY_SEPARATOR . self::RULES_HASH_FILE;

        $this->ensureCacheDirectoryExists();
    }

    /**
     * Get cached analysis results for a specific tool and path
     *
     * @return array<string, mixed>|null
     */
    public function getCachedResults(string $tool, string $path): ?array
    {
        // Try both relative and absolute paths
        $paths = [$path];
        if (!str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $paths[] = $this->projectRoot . DIRECTORY_SEPARATOR . $path;
        } else {
            $paths[] = str_replace($this->projectRoot . DIRECTORY_SEPARATOR, '', $path);
        }

        foreach ($paths as $tryPath) {
            $cacheKey = $this->_generateCacheKey($tool, $tryPath);
            $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . $cacheKey . '.json';

            if (!$this->isCacheValid($tool, $tryPath)) {
                continue;
            }

            if (!file_exists($cacheFile)) {
                continue;
            }

            $content = file_get_contents($cacheFile);
            if ($content === false) {
                continue;
            }

            /** @var array<string, mixed>|null $data */
            $data = json_decode($content, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                continue;
            }

            if ($data === null) {
                continue;
            }

            return $data;
        }

        return null;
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
     */
    public function storeResults(string $tool, string $path, array $results): void
    {
        $cacheKey = $this->_generateCacheKey($tool, $path);
        $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . $cacheKey . '.json';

        $data = [
            'tool' => $tool,
            'path' => $path,
            'results' => $results,
            'timestamp' => time(),
            'file_hashes' => $this->_getCurrentFileHashes($path),
            'rules_hash' => $this->getCurrentRulesHash()
        ];

        $jsonData = json_encode($data, JSON_PRETTY_PRINT);
        if ($jsonData === false) {
            throw new RuntimeException("Failed to encode data for cache file: {$cacheFile}");
        }

        if (file_put_contents($cacheFile, $jsonData) === false) {
            throw new RuntimeException("Failed to write cache file: {$cacheFile}");
        }

        // Also store file hashes in the dedicated file hashes storage
        if (isset($data['file_hashes']) && is_array($data['file_hashes'])) {
            $this->_storeFileHashes($path, $data['file_hashes']);
        }

        $this->updateMetadata($tool, $path, $cacheKey);
    }

    /**
     * Check if cache is valid for the given tool and path
     *
     * @param string $tool Tool name
     * @param string $path File path
     * @return bool True if cache is valid
     */
    public function isCacheValid(string $tool, string $path): bool
    {
        // Try both relative and absolute paths
        $paths = [$path];
        if (!str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $paths[] = $this->projectRoot . DIRECTORY_SEPARATOR . $path;
        } else {
            $paths[] = str_replace($this->projectRoot . DIRECTORY_SEPARATOR, '', $path);
        }

        foreach ($paths as $tryPath) {
            $cacheKey = $this->_generateCacheKey($tool, $tryPath);
            $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . $cacheKey . '.json';

            if (!file_exists($cacheFile)) {
                continue;
            }

            $content = file_get_contents($cacheFile);
            if ($content === false) {
                continue;
            }

            $cleanJsonOutput = trim($content);
            if (empty($cleanJsonOutput)) {
                continue;
            }

            $data = json_decode($cleanJsonOutput, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
                continue;
            }

            // Check if file hashes match
            $cachedHashes = [];
            if (isset($data['file_hashes']) && is_array($data['file_hashes'])) {
                $cachedHashes = $data['file_hashes'];
            }
            $currentHashes = $this->_getCurrentFileHashes($tryPath);

            if ($cachedHashes !== $currentHashes) {
                continue;
            }

            // Check if rules hash matches
            $cachedRulesHash = '';
            if (isset($data['rules_hash']) && is_string($data['rules_hash'])) {
                $cachedRulesHash = $data['rules_hash'];
            }
            $currentRulesHash = $this->getCurrentRulesHash();

            if ($cachedRulesHash === $currentRulesHash) {
                return true;
            }
        }

        return false;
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
        $cachedHashes = $this->_getCachedFileHashes($path);

        // If no cached hashes exist for this path, return empty array
        if (empty($cachedHashes)) {
            return [];
        }

        /** @var array<string, string> $currentHashes */
        $currentHashes = $this->_getCurrentFileHashes($path);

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
        if ($tool === null) {
            // Clear all cache
            $files = glob($this->cacheDir . '/*.json');
            if ($files !== false) {
                foreach ($files as $file) {
                    unlink($file);
                }
            }
        } else {
            // Clear specific tool cache
            $files = glob($this->cacheDir . "/{$tool}_*.json");
            if ($files !== false) {
                foreach ($files as $file) {
                    unlink($file);
                }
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
        $files = glob($this->cacheDir . '/*.json');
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
    private function _generateCacheKey(string $tool, string $path): string
    {
        $pathHash = substr(md5($path), 0, 8);
        return "{$tool}_{$pathHash}";
    }

    /**
     * Get current file hashes for the given path using Symfony Finder
     *
     * @param string $path File path
     * @return array<string, string> File hashes keyed by relative path
     */
    private function _getCurrentFileHashes(string $path): array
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
                ->name('*.php')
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

        return $hashes;
    }

    /**
     * Get cached file hashes for the given path
     */
    private function getCachedFileHashes(string $path): array
    {
        if (!file_exists($this->fileHashesFile)) {
            return [];
        }

        $content = file_get_contents($this->fileHashesFile);
        if ($content === false) {
            return [];
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [];
        }

        if ($data === null) {
            return [];
        }

        /** @var array<string, array<string, string>> $data */
        return $data[$path] ?? [];
    }

    /**
     * Store file hashes for a path
     *
     * @param string $path File path
     * @param array<string, string> $fileHashes File hashes to store
     */
    private function _storeFileHashes(string $path, array $fileHashes): void
    {
        $data = [];

        if (file_exists($this->fileHashesFile)) {
            $content = file_get_contents($this->fileHashesFile);
            if ($content !== false) {
                /** @var array<string, mixed>|null $decodedData */
                $decodedData = json_decode($content, true);
                $data = $decodedData ?? [];
            }
        }

        $data[$path] = $fileHashes;

        /** @var string $jsonData */
        $jsonData = json_encode($data, JSON_PRETTY_PRINT);
        if (file_put_contents($this->fileHashesFile, $jsonData) === false) {
            throw new RuntimeException("Failed to write file hashes: {$this->fileHashesFile}");
        }
    }

    /**
     * Get current rules hash (combines all configuration files)
     */
    private function getCurrentRulesHash(): string
    {
        $rulesFiles = [
            'config/phpcs.xml',
            'config/psalm.xml',
            'config/phpcs.xml.dist',
            'config/psalm.xml.dist',
            'config/phpunit.xml',
            'config/phpunit.xml.dist'
        ];

        $rulesContent = '';

        foreach ($rulesFiles as $file) {
            $filePath = $this->projectRoot . DIRECTORY_SEPARATOR . $file;
            if (file_exists($filePath)) {
                $fileContent = file_get_contents($filePath);
                if ($fileContent !== false) {
                    $rulesContent .= $fileContent;
                }
            }
        }

        return hash('sha256', $rulesContent);
    }

    /**
     * Update cache metadata
     */
    private function updateMetadata(string $tool, string $path, string $cacheKey): void
    {
        $metadata = [];

        if (file_exists($this->metadataFile)) {
            $content = file_get_contents($this->metadataFile);
            if ($content !== false) {
                /** @var array<string, mixed>|null $decodedMetadata */
                $decodedMetadata = json_decode($content, true);
                $metadata = $decodedMetadata ?? [];
            }
        }

        $metadata[$cacheKey] = [
            'tool' => $tool,
            'path' => $path,
            'last_updated' => time(),
            'cache_file' => $cacheKey . '.json'
        ];

        /** @var string $jsonMetadata */
        $jsonMetadata = json_encode($metadata, JSON_PRETTY_PRINT);
        file_put_contents($this->metadataFile, $jsonMetadata);
    }

    /**
     * Ensure cache directory exists
     */
    private function ensureCacheDirectoryExists(): void
    {
        if (!is_dir($this->cacheDir)) {
            if (!mkdir($this->cacheDir, 0755, true)) {
                throw new RuntimeException("Failed to create cache directory: {$this->cacheDir}");
            }
        }
    }

    /**
     * Check if cache is enabled and directory is writable
     */
    public function isCacheEnabled(): bool
    {
        return is_dir($this->cacheDir) && is_writable($this->cacheDir);
    }
}
