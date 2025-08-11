<?php

namespace Sentinel\Utils;

/**
 * Configuration Manager for Sentinel AI
 * Handles loading and managing application configuration
 */
class ConfigManager
{
    private array $config = [];
    private string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
        $this->loadConfig();
    }

    /**
     * Load configuration from various sources
     */
    private function loadConfig(): void
    {
        // Default configuration
        $this->config = $this->getDefaultConfig();

        // Load from sentinel.json if exists
        $configFile = $this->projectRoot . '/sentinel.json';
        if (file_exists($configFile)) {
            $userConfig = json_decode(file_get_contents($configFile), true);
            if (is_array($userConfig)) {
                $this->config = array_merge($this->config, $userConfig);
            }
        }

        // Load from .sentinel/config.json if exists
        $sentinelConfigFile = $this->projectRoot . '/.sentinel/config.json';
        if (file_exists($sentinelConfigFile)) {
            $sentinelConfig = json_decode(file_get_contents($sentinelConfigFile), true);
            if (is_array($sentinelConfig)) {
                $this->config = array_merge($this->config, $sentinelConfig);
            }
        }
    }

    /**
     * Get default configuration
     */
    private function getDefaultConfig(): array
    {
        return [
            'cache' => [
                'enabled' => true,
                'ttl' => 3600, // 1 hour
                'directory' => '.sentinel/cache'
            ],
            'analysis' => [
                'timeout' => 300,
                'parallel_jobs' => 4,
                'memory_limit' => '512M'
            ],
            'phpcs' => [
                'standard' => 'PSR12',
                'ignore' => 'vendor,node_modules,.git',
                'extensions' => 'php'
            ],
            'psalm' => [
                'config' => 'psalm.xml',
                'level' => 3,
                'show_info' => false
            ],
            'security' => [
                'check_dependencies' => true,
                'check_code_patterns' => true,
                'severity_threshold' => 'medium'
            ],
            'architecture' => [
                'max_dependencies' => 10,
                'max_inheritance_depth' => 5,
                'detect_circular_deps' => true,
                'detect_god_classes' => true
            ],
            'reports' => [
                'format' => 'html',
                'output_dir' => 'sentinel-ai-reports',
                'include_metrics' => true
            ],
            'custom_rules' => [
                'enabled' => true,
                'config_file' => '.sentinel/custom-rules.json'
            ]
        ];
    }

    /**
     * Get configuration value by key path (e.g., 'cache.enabled')
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $keys = explode('.', $key);
        $value = $this->config;

        foreach ($keys as $k) {
            if (!is_array($value) || !array_key_exists($k, $value)) {
                return $default;
            }
            $value = $value[$k];
        }

        return $value;
    }

    /**
     * Set configuration value by key path
     */
    public function set(string $key, mixed $value): void
    {
        $keys = explode('.', $key);
        $config = &$this->config;

        while (count($keys) > 1) {
            $k = array_shift($keys);
            if (!isset($config[$k]) || !is_array($config[$k])) {
                $config[$k] = [];
            }
            $config = &$config[$k];
        }

        $config[array_shift($keys)] = $value;
    }

    /**
     * Get all configuration
     */
    public function all(): array
    {
        return $this->config;
    }

    /**
     * Check if configuration key exists
     */
    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * Save current configuration to file
     */
    public function save(string $filename = 'sentinel.json'): bool
    {
        $filepath = $this->projectRoot . '/' . $filename;
        $content = json_encode($this->config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        
        return file_put_contents($filepath, $content) !== false;
    }

    /**
     * Create a sample configuration file
     */
    public function createSampleConfig(): bool
    {
        $sampleConfig = [
            '_comment' => 'Sentinel AI Configuration File',
            'cache' => [
                'enabled' => true,
                'ttl' => 3600
            ],
            'phpcs' => [
                'standard' => 'PSR12',
                'ignore' => 'vendor,tests/fixtures'
            ],
            'reports' => [
                'format' => 'html',
                'output_dir' => 'sentinel-reports'
            ]
        ];

        $filepath = $this->projectRoot . '/sentinel.json.example';
        $content = json_encode($sampleConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        
        return file_put_contents($filepath, $content) !== false;
    }
}
