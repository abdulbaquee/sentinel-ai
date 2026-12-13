<?php

declare(strict_types=1);

namespace Sentinel\Support;

class PhpStanConfigGenerator
{
    private const FRAMEWORK_CONFIGS = [
        'laravel' => [
            'extension' => 'larastan/larastan/extension.neon',
            'bootstrap' => 'bootstrap/app.php',
            'paths' => ['app', 'config', 'database', 'routes', 'tests'],
            'scanDirectories' => ['routes', 'database']
        ],
        'symfony' => [
            'extension' => 'phpstan/phpstan-symfony/extension.neon',
            'bootstrap' => 'public/index.php',
            'paths' => ['src', 'config', 'tests'],
            'scanDirectories' => ['config', 'templates']
        ],
        'codeigniter' => [
            'extension' => 'codeigniter/phpstan-codeigniter/extension.neon',
            'bootstrap' => 'public/index.php',
            'paths' => ['app', 'config', 'tests'],
            'scanDirectories' => ['config', 'system']
        ],
        'cakephp' => [
            'extension' => 'phungduckien/phpstan-cakephp/extension.neon',
            'bootstrap' => 'webroot/index.php',
            'paths' => ['src', 'config', 'tests'],
            'scanDirectories' => ['config', 'templates']
        ],
        'laminas' => [
            'extension' => 'slam/phpstan-laminas-framework/extension.neon',
            'bootstrap' => 'public/index.php',
            'paths' => ['module', 'config', 'tests'],
            'scanDirectories' => ['module', 'config']
        ],
        'yii' => [
            'extension' => 'proget-hq/phpstan-yii2/extension.neon',
            'bootstrap' => 'web/index.php',
            'paths' => ['controllers', 'models', 'components', 'config', 'tests'],
            'scanDirectories' => ['controllers', 'models', 'views']
        ],
    ];

    /**
     * Generates a temporary phpstan.neon file for a specific framework.
     *
     * @param string $framework The name of the detected framework.
     * @param string $tempDir The directory to write the config file in.
     * @param string $projectPath The path to the project being analyzed.
     * @return array{configPath: string|null, fallback: bool, warning: string|null}
     *         Configuration info with fallback status.
     */
    public function generate(
        string $framework,
        string $tempDir,
        string $projectPath = '',
        ?ToolExecutor $tools = null
    ): array {
        if (!isset(self::FRAMEWORK_CONFIGS[$framework])) {
            return ['configPath' => null, 'fallback' => false, 'warning' => "Unsupported framework: {$framework}"];
        }

        // Always generate our own configuration using bundled tools
        // We don't use the target project's phpstan.neon because it references
        // vendor paths that don't exist in our PHAR environment

        // Special handling for Laravel version compatibility. The declared
        // Composer constraint is not an installed version; use locked or
        // installed package metadata only.
        if ($framework === 'laravel') {
            $versionInfo = $this->detectLaravelVersion($projectPath);
            if ($versionInfo['warning'] !== null) {
                return $this->standardFallback($tempDir, $projectPath, $versionInfo['warning']);
            }

            $laravelVersion = $versionInfo['version'];
            if ($laravelVersion !== null) {
                if (!$this->supportsBundledLarastan($laravelVersion)) {
                    $warning = sprintf(
                        'Laravel %s is installed (%s), but bundled Larastan 2.11 supports only '
                        . 'Laravel 9.52.20+, 10.48.28+ or 11.41.3+ below 12. '
                        . 'Using standard PHPStan analysis; Laravel-specific analysis was not run.',
                        $laravelVersion,
                        (string) $versionInfo['source']
                    );

                    return $this->standardFallback($tempDir, $projectPath, $warning);
                }

                if (!is_file($projectPath . '/vendor/laravel/framework/src/Illuminate/Foundation/Application.php')) {
                    return $this->standardFallback(
                        $tempDir,
                        $projectPath,
                        'Laravel is locked at ' . $laravelVersion . ' (' . $versionInfo['source'] . '), '
                        . 'but laravel/framework is not installed in the target vendor directory. '
                        . 'Using standard PHPStan analysis; Laravel-specific analysis was not run.'
                    );
                }
            }
        }

        // Check if required bootstrap files exist for the framework
        $bootstrapFiles = $this->getBootstrapFiles($framework, $projectPath);
        $missingBootstrapFiles = [];

        foreach ($bootstrapFiles as $bootstrapFile) {
            if (!file_exists($projectPath . '/' . $bootstrapFile)) {
                $missingBootstrapFiles[] = $bootstrapFile;
            }
        }

        // If bootstrap files are missing, fall back to standard analysis
        if (!empty($missingBootstrapFiles)) {
            $warning = sprintf(
                "⚠️  %s framework detected, but could not find required bootstrap files: %s. " .
                "Reverting to standard PHPStan analysis. Results may be incomplete.",
                ucfirst($framework),
                implode(', ', $missingBootstrapFiles)
            );

            // Generate a standard PHPStan configuration
            $configContent = $this->generateStandardConfig($tempDir, $projectPath);
            $filePath = rtrim($tempDir, DIRECTORY_SEPARATOR) . '/phpstan-standard.neon';
            file_put_contents($filePath, $configContent);

            return ['configPath' => $filePath, 'fallback' => true, 'warning' => $warning];
        }

        // Generate framework-specific configuration
        $entry = self::FRAMEWORK_CONFIGS[$framework]['extension'];
        $extensionPath = $tools?->getPhpStanExtension($entry) ?? dirname(__DIR__, 2) . '/vendor/' . $entry;
        $configContent = $this->generateFrameworkConfig($framework, $tempDir, $projectPath, $extensionPath);
        $filePath = rtrim($tempDir, DIRECTORY_SEPARATOR) . '/phpstan-' . $framework . '.neon';
        file_put_contents($filePath, $configContent);

        return ['configPath' => $filePath, 'fallback' => false, 'warning' => null];
    }

    /**
     * Detect the installed Laravel/Illuminate version from safe metadata.
     *
     * @return array{version: string|null, source: string|null, warning: string|null}
     */
    private function detectLaravelVersion(string $projectPath): array
    {
        foreach (['laravel/framework', 'illuminate/support'] as $package) {
            $locked = $this->readPackageVersion($projectPath . '/composer.lock', $package);
            $installed = $this->readPackageVersion($projectPath . '/vendor/composer/installed.json', $package);

            if ($locked !== null && $installed !== null && $locked !== $installed) {
                return [
                    'version' => null,
                    'source' => null,
                    'warning' => sprintf(
                        'Laravel version metadata is inconsistent for %s: composer.lock reports %s while '
                        . 'the installed package metadata reports %s. Using standard PHPStan analysis; '
                        . 'Laravel-specific analysis was not run.',
                        $package,
                        $locked,
                        $installed
                    ),
                ];
            }
            if ($installed !== null) {
                return ['version' => $installed, 'source' => 'vendor/composer/installed.json', 'warning' => null];
            }
            if ($locked !== null) {
                return ['version' => $locked, 'source' => 'composer.lock', 'warning' => null];
            }
        }

        $warning = 'Could not determine the installed Laravel version from composer.lock or '
            . 'vendor/composer/installed.json. A composer.json constraint is not treated as an '
            . 'installed version. Using standard PHPStan analysis; Laravel-specific analysis was not run.';

        return ['version' => null, 'source' => null, 'warning' => $warning];
    }

    private function readPackageVersion(string $metadataPath, string $package): ?string
    {
        if (!is_file($metadataPath)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($metadataPath), true);
        if (!is_array($data)) {
            return null;
        }

        $packages = array_merge(
            is_array($data['packages'] ?? null) ? $data['packages'] : [],
            is_array($data['packages-dev'] ?? null) ? $data['packages-dev'] : []
        );

        foreach ($packages as $entry) {
            if (!is_array($entry) || ($entry['name'] ?? null) !== $package) {
                continue;
            }

            $version = $entry['pretty_version'] ?? $entry['version'] ?? null;
            if (!is_string($version) || str_starts_with($version, 'dev-')) {
                return null;
            }

            $version = ltrim($version, 'v');
            if (preg_match('/^(\d+)\.(\d+)\.(\d+)/', $version, $matches) !== 1) {
                return null;
            }

            return sprintf('%d.%d.%d', (int) $matches[1], (int) $matches[2], (int) $matches[3]);
        }

        return null;
    }

    private function supportsBundledLarastan(string $version): bool
    {
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)/', $version, $matches) !== 1) {
            return false;
        }

        $normalized = sprintf('%d.%d.%d', (int) $matches[1], (int) $matches[2], (int) $matches[3]);
        $major = (int) $matches[1];

        return match ($major) {
            9 => version_compare($normalized, '9.52.20', '>='),
            10 => version_compare($normalized, '10.48.28', '>='),
            11 => version_compare($normalized, '11.41.3', '>='),
            default => false,
        };
    }

    /**
     * @return array{configPath: string, fallback: bool, warning: string}
     */
    private function standardFallback(string $tempDir, string $projectPath, string $warning): array
    {
        $configContent = $this->generateStandardConfig($tempDir, $projectPath);
        $filePath = rtrim($tempDir, DIRECTORY_SEPARATOR) . '/phpstan-standard.neon';
        file_put_contents($filePath, $configContent);

        return ['configPath' => $filePath, 'fallback' => true, 'warning' => $warning];
    }

    /**
     * Get the required bootstrap files for a framework.
     */
    private function getBootstrapFiles(string $framework, string $projectPath): array
    {
        $bootstrapFiles = [];

        switch ($framework) {
            case 'laravel':
                $bootstrapFiles = ['bootstrap/app.php'];
                break;
            case 'symfony':
                $bootstrapFiles = ['public/index.php'];
                break;
            case 'codeigniter':
                $bootstrapFiles = ['public/index.php'];
                break;
            case 'cakephp':
                $bootstrapFiles = ['webroot/index.php'];
                break;
            case 'laminas':
                $bootstrapFiles = ['public/index.php'];
                break;
            case 'yii':
                $bootstrapFiles = ['web/index.php'];
                break;
        }

        return $bootstrapFiles;
    }

    /**
     * Generate a standard PHPStan configuration (fallback) with absolute paths.
     */
    private function generateStandardConfig(string $tempDir, string $projectPath): string
    {
        $base = rtrim(realpath($projectPath), DIRECTORY_SEPARATOR);

        $exclude = [
            $base . '/vendor',
            $base . '/node_modules',
            $base . '/storage',
            $base . '/cache',
            $base . '/tmp',
            $base . '/temp',
            $base . '/build',
            $base . '/dist',
            $base . '/coverage',
            $base . '/.phpunit.cache',
            $base . '/.git',
            $base . '/.github',
        ];

        $config = "parameters:\n" .
               "    level: 5\n" .
               "    tmpDir: " . $this->encodePath($tempDir . '/phpstan/cache') . "\n" .
               "    paths:\n" .
               "        - " . $this->encodePath($base) . "\n" .
               "    excludePaths:\n";

        foreach ($exclude as $excludePath) {
            $config .= "        - " . $this->encodePath($excludePath) . "\n";
        }

        return $config;
    }

    /**
     * Generate a framework-specific PHPStan configuration with absolute paths.
     */
    private function generateFrameworkConfig(
        string $framework,
        string $tempDir,
        string $projectPath,
        string $extensionPath
    ): string {
        $config = self::FRAMEWORK_CONFIGS[$framework];
        $base = rtrim(realpath($projectPath), DIRECTORY_SEPARATOR);

        // Analyze only framework directories that exist in this project. PHPStan
        // fails closed on missing scan directories, and not every framework uses
        // the same layout.
        $paths = [];
        foreach ($config['paths'] as $directory) {
            $candidate = $base . '/' . $directory;
            if (is_dir($candidate)) {
                $paths[] = $candidate;
            }
        }
        if ($paths === []) {
            $paths[] = $base;
        }

        $exclude = [
            $base . '/vendor',
            $base . '/storage',
            $base . '/bootstrap/cache',
            $base . '/node_modules',
            $base . '/public/build',
            $base . '/.git',
            $base . '/.github',
        ];

        // Build scan directories from the framework layout, excluding absent ones.
        $scanDirectories = [];
        foreach ($config['scanDirectories'] as $dir) {
            $candidate = $base . '/' . $dir;
            if (is_dir($candidate)) {
                $scanDirectories[] = $candidate;
            }
        }

        $extension = $this->encodePath($extensionPath);
        $cache = $this->encodePath($tempDir . '/phpstan/cache');
        $generatedConfig = <<<NEON
includes:
    - {$extension}

parameters:
    level: 6
    tmpDir: {$cache}
    paths:
NEON;

        foreach ($paths as $path) {
            $generatedConfig .= "\n        - " . $this->encodePath($path);
        }

        $generatedConfig .= "\n    excludePaths:\n        analyseAndScan:";

        foreach ($exclude as $excludePath) {
            $generatedConfig .= "\n            - " . $this->encodePath($excludePath);
        }

        $bootstrap = $this->encodePath($base . '/' . $config['bootstrap']);
        $generatedConfig .= "\n\n    bootstrapFiles:\n        - {$bootstrap}";

        if ($scanDirectories !== []) {
            $generatedConfig .= "\n\n    scanDirectories:";
            foreach ($scanDirectories as $scanDir) {
                $generatedConfig .= "\n        - " . $this->encodePath($scanDir);
            }
        }

        $generatedConfig .= "\n";

        return $generatedConfig;
    }
    private function encodePath(string $path): string
    {
        return json_encode(
            str_replace('%', '%%', $path),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }
}
