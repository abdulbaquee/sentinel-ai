<?php

declare(strict_types=1);

namespace Sentinel\Support;

class PhpStanConfigGenerator
{
    private const FRAMEWORK_CONFIGS = [
        'laravel' => [
            'extension' => 'larastan/larastan/extension.neon',
            'bootstrap' => 'bootstrap/app.php',
            'scanDirectories' => ['routes', 'database']
        ],
        'symfony' => [
            'extension' => 'phpstan/phpstan-symfony/extension.neon',
            'bootstrap' => 'public/index.php',
            'scanDirectories' => ['config', 'templates']
        ],
        'codeigniter' => [
            'extension' => 'codeigniter/phpstan-codeigniter/extension.neon',
            'bootstrap' => 'public/index.php',
            'scanDirectories' => ['config', 'system']
        ],
        'cakephp' => [
            'extension' => 'phungduckien/phpstan-cakephp/extension.neon',
            'bootstrap' => 'webroot/index.php',
            'scanDirectories' => ['config', 'templates']
        ],
        'laminas' => [
            'extension' => 'slam/phpstan-laminas-framework/extension.neon',
            'bootstrap' => 'public/index.php',
            'scanDirectories' => ['module', 'config']
        ],
        'yii' => [
            'extension' => 'proget-hq/phpstan-yii2/extension.neon',
            'bootstrap' => 'web/index.php',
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
    public function generate(string $framework, string $tempDir, string $projectPath = ''): array
    {
        if (!isset(self::FRAMEWORK_CONFIGS[$framework])) {
            return ['configPath' => null, 'fallback' => false, 'warning' => "Unsupported framework: {$framework}"];
        }

        // Always generate our own configuration using bundled tools
        // We don't use the target project's phpstan.neon because it references
        // vendor paths that don't exist in our PHAR environment

        // Special handling for Laravel version compatibility
        if ($framework === 'laravel') {
            $laravelVersion = $this->detectLaravelVersion($projectPath);
            if ($laravelVersion) {
                // Larastan 2.x supports Laravel 9.52.20+ to 11.15.x
                // Larastan 3.x supports Laravel 11.16+
                if (version_compare($laravelVersion, '11.16', '>=')) {
                    $warning = sprintf(
                        "⚠️  Laravel %s detected, but Larastan 3.0+ is required for Laravel 11.16+. " .
                        "Using standard PHPStan analysis instead. For full Laravel support, " .
                        "upgrade to Larastan 3.0+.",
                        $laravelVersion
                    );

                    $configContent = $this->generateStandardConfig($tempDir, $projectPath);
                    $filePath = rtrim($tempDir, DIRECTORY_SEPARATOR) . '/phpstan-standard.neon';
                    file_put_contents($filePath, $configContent);

                    return ['configPath' => $filePath, 'fallback' => true, 'warning' => $warning];
                } elseif (version_compare($laravelVersion, '9.52.20', '<')) {
                    $warning = sprintf(
                        "⚠️  Laravel %s detected, but Larastan 2.x requires Laravel 9.52.20+. " .
                        "Using standard PHPStan analysis instead. For full Laravel support, " .
                        "upgrade to Laravel 9.52.20+.",
                        $laravelVersion
                    );

                    $configContent = $this->generateStandardConfig($tempDir, $projectPath);
                    $filePath = rtrim($tempDir, DIRECTORY_SEPARATOR) . '/phpstan-standard.neon';
                    file_put_contents($filePath, $configContent);

                    return ['configPath' => $filePath, 'fallback' => true, 'warning' => $warning];
                }
                // Laravel 9.52.20+ to 11.15.x will use Larastan 2.x (our current version)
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
        $configContent = $this->generateFrameworkConfig($framework, $tempDir, $projectPath);
        $filePath = rtrim($tempDir, DIRECTORY_SEPARATOR) . '/phpstan-' . $framework . '.neon';
        file_put_contents($filePath, $configContent);

        return ['configPath' => $filePath, 'fallback' => false, 'warning' => null];
    }

    /**
     * Detect Laravel version from composer.json
     */
    private function detectLaravelVersion(string $projectPath): ?string
    {
        $composerJsonPath = $projectPath . '/composer.json';
        if (!file_exists($composerJsonPath)) {
            return null;
        }

        $composerData = json_decode(file_get_contents($composerJsonPath), true);
        if (!$composerData || !isset($composerData['require']['laravel/framework'])) {
            return null;
        }

        $versionConstraint = $composerData['require']['laravel/framework'];

        // Extract version from constraint like "^12.0" -> "12.0"
        if (preg_match('/^[\^~]?(\d+\.\d+)/', $versionConstraint, $matches)) {
            return $matches[1];
        }

        return null;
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
               "    tmpDir: " . var_export($tempDir . '/phpstan/cache', true) . "\n" .
               "    paths:\n" .
               "        - {$base}\n" .
               "    excludePaths:\n";

        foreach ($exclude as $excludePath) {
            $config .= "        - {$excludePath}\n";
        }

        return $config;
    }

    /**
     * Generate a framework-specific PHPStan configuration with absolute paths.
     */
    private function generateFrameworkConfig(string $framework, string $tempDir, string $projectPath): string
    {
        $config = self::FRAMEWORK_CONFIGS[$framework];
        $base = rtrim(realpath($projectPath), DIRECTORY_SEPARATOR);

        // Define paths to analyze - be more explicit about source directories
        $paths = [
            $base . '/app',
            $base . '/config',
            $base . '/database',
            $base . '/routes',
            $base . '/tests'
        ];

        $exclude = [
            $base . '/vendor',
            $base . '/storage',
            $base . '/bootstrap/cache',
            $base . '/node_modules',
            $base . '/public/build',
            $base . '/.git',
            $base . '/.github',
        ];

        // Build scan directories
        $scanDirectories = [];
        foreach ($config['scanDirectories'] as $dir) {
            $scanDirectories[] = $base . '/' . $dir;
        }

        $generatedConfig = <<<NEON
includes:
    - vendor/{$config['extension']}

parameters:
    level: 6
    tmpDir: {$tempDir}/phpstan/cache
    paths:
NEON;

        foreach ($paths as $path) {
            $generatedConfig .= "\n        - {$path}";
        }

        $generatedConfig .= "\n    excludePaths:\n        analyseAndScan:";

        foreach ($exclude as $excludePath) {
            $generatedConfig .= "\n            - {$excludePath}";
        }

        $generatedConfig .= "\n\n    bootstrapFiles:\n        - {$base}/{$config['bootstrap']}";

        $generatedConfig .= "\n\n    scanDirectories:";
        foreach ($scanDirectories as $scanDir) {
            $generatedConfig .= "\n        - {$scanDir}";
        }

        $generatedConfig .= "\n";

        // Log the generated configuration for debugging
        error_log("Generated PHPStan config for {$framework} (absolute paths):\n{$generatedConfig}");

        return $generatedConfig;
    }
}
