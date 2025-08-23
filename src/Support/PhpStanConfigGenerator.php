<?php

declare(strict_types=1);

namespace Sentinel\Support;

class PhpStanConfigGenerator
{
    private const FRAMEWORK_CONFIGS = [
        'laravel' => [
            'extension' => "includes:\n    - %rootDir%/vendor/larastan/larastan/extension.neon",
            'bootstrap' => "bootstrapFiles:\n    - bootstrap/app.php",
            'paths' => "paths:\n    - app\n    - config\n    - database\n    - routes\n    - tests"
        ],
        'symfony' => [
            'extension' => "includes:\n    - %rootDir%/vendor/phpstan/phpstan-symfony/extension.neon",
            'bootstrap' => "bootstrapFiles:\n    - public/index.php",
            'paths' => "paths:\n    - src\n    - config\n    - templates"
        ],
        'codeigniter' => [
            'extension' => "includes:\n    - %rootDir%/vendor/codeigniter/phpstan-codeigniter/extension.neon",
            'bootstrap' => "bootstrapFiles:\n    - public/index.php",
            'paths' => "paths:\n    - app\n    - config\n    - system"
        ],
        'cakephp' => [
            'extension' => "includes:\n    - %rootDir%/vendor/phungduckien/phpstan-cakephp/extension.neon",
            'bootstrap' => "bootstrapFiles:\n    - webroot/index.php",
            'paths' => "paths:\n    - src\n    - config\n    - templates"
        ],
        'laminas' => [
            'extension' => "includes:\n    - %rootDir%/vendor/slam/phpstan-laminas-framework/extension.neon",
            'bootstrap' => "bootstrapFiles:\n    - public/index.php",
            'paths' => "paths:\n    - module\n    - config"
        ],
        'yii' => [
            'extension' => "includes:\n    - %rootDir%/vendor/proget-hq/phpstan-yii2/extension.neon",
            'bootstrap' => "bootstrapFiles:\n    - web/index.php",
            'paths' => "paths:\n    - controllers\n    - models\n    - views"
        ],
    ];

    /**
     * Generates a temporary phpstan.neon file for a specific framework.
     *
     * @param string $framework The name of the detected framework.
     * @param string $tempDir The directory to write the config file in.
     * @param string $projectPath The path to the project being analyzed.
     * @return array{configPath: string|null, fallback: bool, warning: string|null} Configuration info with fallback status.
     */
    public function generate(string $framework, string $tempDir, string $projectPath = ''): array
    {
        if (!isset(self::FRAMEWORK_CONFIGS[$framework])) {
            return ['configPath' => null, 'fallback' => false, 'warning' => "Unsupported framework: {$framework}"];
        }

        // Check if the project already has a phpstan.neon configuration file
        $existingConfigPath = $projectPath . '/phpstan.neon';
        if (file_exists($existingConfigPath)) {
            // Check if PHPStan is available in the target project
            $phpstanPath = $projectPath . '/vendor/bin/phpstan';
            if (!file_exists($phpstanPath)) {
                $warning = "⚠️  Laravel framework detected with phpstan.neon configuration, but PHPStan is not installed in the project. Reverting to standard PHPStan analysis. Results may be incomplete.";
                
                // Generate a standard PHPStan configuration
                $configContent = $this->generateStandardConfig($tempDir);
                $filePath = rtrim($tempDir, DIRECTORY_SEPARATOR) . '/phpstan-standard.neon';
                file_put_contents($filePath, $configContent);
                
                return ['configPath' => $filePath, 'fallback' => true, 'warning' => $warning];
            }
            
            // Use the existing configuration file
            return ['configPath' => $existingConfigPath, 'fallback' => false, 'warning' => null];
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
                "⚠️  %s framework detected, but could not find required bootstrap files: %s. Reverting to standard PHPStan analysis. Results may be incomplete.",
                ucfirst($framework),
                implode(', ', $missingBootstrapFiles)
            );
            
            // Generate a standard PHPStan configuration
            $configContent = $this->generateStandardConfig($tempDir);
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
     * Generate a standard PHPStan configuration (fallback).
     */
    private function generateStandardConfig(string $tempDir): string
    {
        return "parameters:\n" .
               "    level: 5\n" .
               "    tmpDir: " . var_export($tempDir . '/phpstan/cache', true) . "\n" .
               "    paths:\n" .
               "        - .\n" .
               "    excludePaths:\n" .
               "        - vendor\n" .
               "        - node_modules\n" .
               "        - storage\n" .
               "        - cache\n" .
               "        - tmp\n" .
               "        - temp\n" .
               "        - build\n" .
               "        - dist\n" .
               "        - coverage\n" .
               "        - .phpunit.cache\n";
    }

    /**
     * Generate a framework-specific PHPStan configuration.
     */
    private function generateFrameworkConfig(string $framework, string $tempDir, string $projectPath): string
    {
        $config = self::FRAMEWORK_CONFIGS[$framework];
        
        return "parameters:\n" .
               "    level: 5\n" .
               "    tmpDir: " . var_export($tempDir . '/phpstan/cache', true) . "\n" .
               "    " . $config['paths'] . "\n" .
               "    " . $config['bootstrap'] . "\n" .
               "\n" .
               $config['extension'] . "\n";
    }
    
    /**
     * Checks if the framework extension is available in the target project.
     */
    private function isFrameworkExtensionAvailable(string $framework, string $projectPath): bool
    {
        if (empty($projectPath)) {
            return false;
        }
        
        $extensionPaths = [
            'laravel' => $projectPath . '/vendor/larastan/larastan/extension.neon',
            'symfony' => $projectPath . '/vendor/phpstan/phpstan-symfony/extension.neon',
            'codeigniter' => $projectPath . '/vendor/codeigniter/phpstan-codeigniter/extension.neon',
            'cakephp' => $projectPath . '/vendor/phungduckien/phpstan-cakephp/extension.neon',
            'laminas' => $projectPath . '/vendor/slam/phpstan-laminas-framework/extension.neon',
            'yii' => $projectPath . '/vendor/proget-hq/phpstan-yii2/extension.neon',
        ];
        
        return isset($extensionPaths[$framework]) && file_exists($extensionPaths[$framework]);
    }
}
