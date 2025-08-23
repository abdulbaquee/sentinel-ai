<?php

declare(strict_types=1);

namespace Sentinel\Support;

use Phar;
use InvalidArgumentException;
use RuntimeException;

class ToolExecutor
{
    private ?string $tempDir = null;
    private bool $isPhar = false;

    public function __construct()
    {
        $this->isPhar = Phar::running(false) !== '';

        if ($this->isPhar) {
            register_shutdown_function([$this, 'cleanup']);
        }
    }

    public function getExecutablePath(string $toolName): string
    {
        $toolMapping = $this->getToolMapping();

        if (!isset($toolMapping[$toolName])) {
            throw new InvalidArgumentException("Unknown tool: {$toolName}");
        }

        if (!$this->isPhar) {
            // Development mode - return relative path to vendor/bin
            return "vendor/bin/{$toolName}";
        }

        // Production mode - extract and execute
        $this->createTempDir();

                $vendorPath = $toolMapping[$toolName];
        $pharPath = Phar::running(false);

        // Create a wrapper script for the tool
        $wrapperPath = $this->createToolWrapper($toolName, $pharPath);

        // For PHPStan, also extract the config file and framework extensions
        if ($toolName === 'phpstan') {
            $this->extractPhpStanConfig($pharPath);
            $this->extractFrameworkExtensions($pharPath);
        }

        return $wrapperPath;
    }

    private function createTempDir(): void
    {
        if ($this->tempDir !== null) {
            return;
        }

        $baseTempDir = sys_get_temp_dir() . '/sentinel';

        // Create base sentinel temp directory if it doesn't exist
        if (!is_dir($baseTempDir)) {
            if (!mkdir($baseTempDir, 0755, true)) {
                throw new RuntimeException("Failed to create base temp directory: {$baseTempDir}");
            }
        }

        // Create unique run directory
        $runId = uniqid('run-', true);
        $this->tempDir = $baseTempDir . '/' . $runId;

        if (!mkdir($this->tempDir, 0755, true)) {
            throw new RuntimeException("Failed to create temp directory: {$this->tempDir}");
        }
    }

    public function cleanup(): void
    {
        if ($this->tempDir === null || !is_dir($this->tempDir)) {
            return;
        }

        $this->removeDirectory($this->tempDir);
        $this->tempDir = null;
    }

    public function getTempDir(): ?string
    {
        return $this->tempDir;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . '/' . $file;

            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }

    private function getToolMapping(): array
    {
        return [
            'phpcs' => 'vendor/squizlabs/php_codesniffer/bin/phpcs',
            'phpstan' => 'vendor/phpstan/phpstan/phpstan.phar',
            'phpmetrics' => 'vendor/phpmetrics/phpmetrics/bin/phpmetrics',
        ];
    }

    private function createToolWrapper(string $toolName, string $pharPath): string
    {
        $this->createTempDir();

        // Create a unique wrapper file
        $wrapperPath = $this->tempDir . '/' . $toolName . '_wrapper.php';

        // Generate wrapper content based on tool
        $wrapperContent = $this->generateWrapperContent($toolName, $pharPath);

        file_put_contents($wrapperPath, $wrapperContent);
        chmod($wrapperPath, 0755);

        return $wrapperPath;
    }

    private function extractPhpStanConfig(string $pharPath): void
    {
        static $configExtracted = false;

        if ($configExtracted) {
            return;
        }

        $configPharPath = "phar://{$pharPath}/config/phpstan.neon";
        if (!file_exists($configPharPath)) {
            throw new RuntimeException("PHPStan config not found in PHAR at {$configPharPath}");
        }

        $tempConfigDir = sys_get_temp_dir() . '/sentinel_config';
        if (!is_dir($tempConfigDir)) {
            mkdir($tempConfigDir, 0755, true);
        }

        $tempConfigFile = $tempConfigDir . '/phpstan.neon';
        $configContent = file_get_contents($configPharPath);

        // Adjust the config content to work with extracted tools
        file_put_contents($tempConfigFile, $configContent);

        // Store the path in a global for the PhpStanRunner to access
        $GLOBALS['sentinel_phpstan_config'] = $tempConfigFile;

        // Clean up on shutdown
        register_shutdown_function(function () use ($tempConfigFile, $tempConfigDir) {
            if (file_exists($tempConfigFile)) {
                unlink($tempConfigFile);
            }
            if (is_dir($tempConfigDir) && count(scandir($tempConfigDir)) == 2) { // only . and ..
                rmdir($tempConfigDir);
            }
        });

        $configExtracted = true;
    }

    private function extractFrameworkExtensions(string $pharPath): void
    {
        static $extensionsExtracted = false;

        if ($extensionsExtracted) {
            return;
        }

        $this->createTempDir();
        $vendorDir = $this->tempDir . '/vendor';

        if (!is_dir($vendorDir)) {
            mkdir($vendorDir, 0755, true);
        }

        // Extract Larastan extension
        $larastanSource = "phar://{$pharPath}/vendor/larastan";
        $larastanTarget = $vendorDir . '/larastan';

        if (is_dir($larastanSource)) {
            $this->copyDirectory($larastanSource, $larastanTarget);
        }

        // Extract other framework extensions as needed
        $extensions = [
            'phpstan-symfony' => 'phpstan/phpstan-symfony',
            'phpstan-codeigniter' => 'codeigniter/phpstan-codeigniter',
            'phpstan-cakephp' => 'phungduckien/phpstan-cakephp',
            'phpstan-laminas-framework' => 'slam/phpstan-laminas-framework',
            'phpstan-yii2' => 'proget-hq/phpstan-yii2',
        ];

        foreach ($extensions as $extensionName => $extensionPath) {
            $source = "phar://{$pharPath}/vendor/{$extensionPath}";
            $target = $vendorDir . '/' . $extensionPath;

            if (is_dir($source)) {
                $this->copyDirectory($source, $target);
            }
        }

        $extensionsExtracted = true;
    }

    private function copyDirectory(string $source, string $target): void
    {
        if (!is_dir($source)) {
            return;
        }

        if (!is_dir($target)) {
            mkdir($target, 0755, true);
        }

        $files = scandir($source);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $sourcePath = $source . '/' . $file;
            $targetPath = $target . '/' . $file;

            if (is_dir($sourcePath)) {
                $this->copyDirectory($sourcePath, $targetPath);
            } else {
                copy($sourcePath, $targetPath);
            }
        }
    }

    private function generateWrapperContent(string $toolName, string $pharPath): string
    {
        switch ($toolName) {
            case 'phpcs':
                return $this->createPhpcsWrapper($pharPath);
            case 'phpstan':
                return $this->createPhpstanWrapper($pharPath);
            case 'phpmetrics':
                return $this->createPhpmetricsWrapper($pharPath);
            default:
                throw new InvalidArgumentException("Unsupported tool: {$toolName}");
        }
    }

    private function createPhpcsWrapper(string $pharPath): string
    {
        return "#!/usr/bin/env php\n<?php\n" .
               "// PHPCS wrapper for PHAR execution\n\n" .
               "// Suppress ALL deprecation warnings aggressively\n" .
               "error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT & ~E_USER_DEPRECATED);\n" .
               "ini_set('display_errors', '0');\n" .
               "ini_set('log_errors', '0');\n\n" .
               "// Load the main autoloader\n" .
               "require_once 'phar://{$pharPath}/vendor/autoload.php';\n\n" .
               "// Set up error handling to completely suppress deprecations\n" .
               "set_error_handler(function(\$severity, \$message, \$file, \$line) {\n" .
               "    // Only handle critical errors, suppress everything else\n" .
               "    if ((\$severity & E_ERROR) || (\$severity & E_PARSE) || (\$severity & E_CORE_ERROR)) {\n" .
               "        throw new ErrorException(\$message, 0, \$severity, \$file, \$line);\n" .
               "    }\n" .
               "    // Completely ignore deprecations, warnings, and notices\n" .
               "    return true;\n" .
               "}, E_ALL);\n\n" .
               "try {\n" .
               "    // Capture output to prevent deprecation warnings from interfering\n" .
               "    ob_start();\n" .
               "    \n" .
               "    // Include PHPCS entry point\n" .
               "    include_once 'phar://{$pharPath}/vendor/squizlabs/php_codesniffer/bin/phpcs';\n" .
               "    \n" .
               "    // Get the output and clean the buffer\n" .
               "    \$output = ob_get_clean();\n" .
               "    \n" .
               "    // Output the result\n" .
               "    echo \$output;\n" .
               "} catch (Throwable \$e) {\n" .
               "    fwrite(STDERR, \"PHPCS execution failed: \" . \$e->getMessage() . \"\\n\");\n" .
               "    fwrite(STDERR, \"File: \" . \$e->getFile() . \":\" . \$e->getLine() . \"\\n\");\n" .
               "    fwrite(STDERR, \"Trace: \" . \$e->getTraceAsString() . \"\\n\");\n" .
               "    exit(255);\n" .
               "}\n";
    }

    private function createPhpstanWrapper(string $pharPath): string
    {
        return <<<PHP
#!/usr/bin/env php
<?php
// PHPStan wrapper for PHAR execution
// Extracts and runs PHPStan PHAR directly with framework extensions

try {
    // Extract PHPStan PHAR from our PHAR to temp location
    \$sentinelPhar = new Phar('{$pharPath}');
    \$phpstanPharData = \$sentinelPhar['vendor/phpstan/phpstan/phpstan.phar']->getContent();
    
    \$tempPharPath = tempnam(sys_get_temp_dir(), 'phpstan_') . '.phar';
    file_put_contents(\$tempPharPath, \$phpstanPharData);
    
    // Register cleanup
    register_shutdown_function(function () use (\$tempPharPath) {
        if (file_exists(\$tempPharPath)) {
            unlink(\$tempPharPath);
        }
    });
    
    // Build command to run extracted PHPStan PHAR directly
    \$phpBinary = PHP_BINARY;
    \$args = array_slice(\$argv, 1); // Remove script name
    \$command = escapeshellcmd(\$phpBinary) . ' ' . escapeshellarg(\$tempPharPath);
    
    foreach (\$args as \$arg) {
        \$command .= ' ' . escapeshellarg(\$arg);
    }
    
    // Execute PHPStan and pass through output
    \$descriptorspec = [
        0 => ['pipe', 'r'],  // stdin
        1 => ['pipe', 'w'],  // stdout
        2 => ['pipe', 'w']   // stderr
    ];
    
    \$process = proc_open(\$command, \$descriptorspec, \$pipes);
    
    if (is_resource(\$process)) {
        fclose(\$pipes[0]); // Close stdin
        
        \$output = stream_get_contents(\$pipes[1]);
        \$error = stream_get_contents(\$pipes[2]);
        
        fclose(\$pipes[1]);
        fclose(\$pipes[2]);
        
        \$exitCode = proc_close(\$process);
        
        // Output results
        echo \$output;
        if (!empty(\$error)) {
            fwrite(STDERR, \$error);
        }
        
        exit(\$exitCode);
    } else {
        throw new Exception('Failed to start PHPStan process');
    }
    
} catch (Throwable \$e) {
    fwrite(STDERR, "PHPStan execution failed: " . \$e->getMessage() . "\n");
    exit(1);
}
PHP;
    }

    private function createPhpmetricsWrapper(string $pharPath): string
    {
        return "#!/usr/bin/env php\n<?php\n" .
               "// PhpMetrics wrapper for PHAR execution\n\n" .
               "// Suppress deprecation warnings from PhpMetrics itself\n" .
               "error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);\n\n" .
               "// Load the main autoloader\n" .
               "require_once 'phar://{$pharPath}/vendor/autoload.php';\n\n" .
               "// Set up error handling for critical errors only\n" .
               "set_error_handler(function(\$severity, \$message, \$file, \$line) {\n" .
               "    if ((\$severity & E_ERROR) || (\$severity & E_PARSE) || (\$severity & E_CORE_ERROR)) {\n" .
               "        throw new ErrorException(\$message, 0, \$severity, \$file, \$line);\n" .
               "    }\n" .
               "    // Silently ignore deprecations and warnings\n" .
               "    return true;\n" .
               "});\n\n" .
               "try {\n" .
               "    // Include PhpMetrics entry point\n" .
               "    include_once 'phar://{$pharPath}/vendor/phpmetrics/phpmetrics/bin/phpmetrics';\n" .
               "} catch (Throwable \$e) {\n" .
               "    fwrite(STDERR, \"PhpMetrics execution failed: \" . \$e->getMessage() . \"\\n\");\n" .
               "    exit(255);\n" .
               "}\n";
    }
}
