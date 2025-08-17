<?php

declare(strict_types=1);

namespace Sentinel\Utils;

/**
 * Trait for PHAR-aware binary execution using tool extraction
 */
trait PharAwareTrait
{
    /**
     * Get the appropriate binary command for the current execution context
     * Following ChatGPT's robust approach for CWD and absolute paths
     *
     * @param string $tool The tool name (e.g., 'phpcs', 'psalm')
     * @param string $targetProjectRoot The project root where analysis should run
     * @return array The command array [binary, ...args] ready for Process
     */
    public function getBinaryCommandArray(string $tool, string $targetProjectRoot): array
    {
        if (\Phar::running()) {
            // PHAR mode: Extract tool and use PHP_BINARY for execution
            $executablePath = $this->extractToolToTemp($tool, $targetProjectRoot);
            return [PHP_BINARY, $executablePath];
        } else {
            // Regular execution - use vendor/bin with PHP_BINARY for consistency
            $vendorBin = $targetProjectRoot . "/vendor/bin/$tool";
            if (file_exists($vendorBin)) {
                return [PHP_BINARY, $vendorBin];
            }
            // Fallback to relative path
            return ["vendor/bin/$tool"];
        }
    }

    /**
     * Legacy method for backward compatibility
     * @deprecated Use getBinaryCommandArray instead
     */
    public function getBinaryCommand(string $tool): string
    {
        if (\Phar::running()) {
            $executablePath = $this->extractToolToTemp($tool);
            return "php \"{$executablePath}\"";
        } else {
            return "vendor/bin/$tool";
        }
    }

    /**
     * Extract a tool from the PHAR to a temporary file for execution
     * Implements ChatGPT's suggestion for robust tool extraction
     *
     * @param string $tool The tool name
     * @param string|null $targetProjectRoot The project root where analysis will run
     * @return string The path to the temporary executable
     */
    private function extractToolToTemp(string $tool, ?string $targetProjectRoot = null): string
    {
        $toolPaths = [
            'phpcs' => 'vendor/squizlabs/php_codesniffer/bin/phpcs',
            'phpcbf' => 'vendor/squizlabs/php_codesniffer/bin/phpcbf',
            'phpstan' => 'vendor/phpstan/phpstan/phpstan',
            'phpmetrics' => 'vendor/phpmetrics/phpmetrics/bin/phpmetrics',
            'phpcpd' => 'vendor/sebastian/phpcpd/phpcpd'
        ];

        if (!isset($toolPaths[$tool])) {
            throw new \InvalidArgumentException("Tool '$tool' is not supported in PHAR mode");
        }

        $pharPath = \Phar::running(false);
        $toolPath = $toolPaths[$tool];
        $pharToolPath = "phar://{$pharPath}/{$toolPath}";

        // Check if tool exists in PHAR
        if (!file_exists($pharToolPath)) {
            throw new \RuntimeException("Tool '{$tool}' not found in PHAR at {$pharToolPath}");
        }

        // Create a unique temporary file
        $tempFile = tempnam(sys_get_temp_dir(), "sentinel_tool_{$tool}_") . '.php';

        // Get the tool content and modify it to work with robust approach
        $toolContent = file_get_contents($pharToolPath);
        $modifiedContent = $this->createRobustToolWrapper($tool, $toolContent, $pharPath, $targetProjectRoot);

        file_put_contents($tempFile, $modifiedContent);
        chmod($tempFile, 0755);

        // For phpstan, also extract the config file
        if ($tool === 'phpstan') {
            $this->extractPhpStanConfig($pharPath);
        }

        // Make sure we clean up the temp file when script ends
        register_shutdown_function(function () use ($tempFile) {
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }
        });

        return $tempFile;
    }

    /**
     * Create robust tool wrapper for better PHAR compatibility
     *
     * @param string $tool The tool name (phpstan, phpcs, etc.)
     * @param string $originalContent The original file content to analyze
     * @param string $pharPath Path to the PHAR file
     * @param string|null $targetProjectRoot Target project root
     *
     * @return string The wrapper content
     */
    private function createRobustToolWrapper(
        string $tool,
        string $originalContent,
        string $pharPath,
        ?string $targetProjectRoot = null
    ): string {
        switch ($tool) {
            case 'phpstan':
                // PHPStan wrapper that handles autoloader and paths correctly
                return $this->createPhpStanWrapper($pharPath);

            case 'phpcs':
                // PHPCS wrapper with proper autoloader handling
                return $this->createPhpcsWrapper($pharPath);

            case 'phpcbf':
                // PHPCBF wrapper with proper file modification support
                return $this->_createPhpcbfWrapper($pharPath);

            case 'phpmetrics':
                // PhpMetrics wrapper with proper paths
                return $this->createPhpMetricsWrapper($pharPath);

            case 'phpcpd':
                // PHPCpd wrapper (already working but make it consistent)
                return $this->createPhpcpdWrapper($pharPath);

            default:
                // Fallback: try to fix autoloader paths in original content
                return $this->fixAutoloaderPaths($originalContent, $pharPath);
        }
    }

    /**
     * Create robust PHPStan wrapper
     */
    private function createPhpStanWrapper(string $pharPath): string
    {
        return "#!/usr/bin/env php\n<?php\n" .
               "// PHPStan wrapper for PHAR execution\n" .
               "// Extracts and runs PHPStan PHAR directly\n\n" .
               "try {\n" .
               "    // Extract PHPStan PHAR from our PHAR to temp location\n" .
               "    \$sentinelPhar = new Phar('{$pharPath}');\n" .
               "    \$phpstanPharData = \$sentinelPhar['vendor/phpstan/phpstan/phpstan.phar']->getContent();\n" .
               "    \n" .
               "    \$tempPharPath = tempnam(sys_get_temp_dir(), 'phpstan_') . '.phar';\n" .
               "    file_put_contents(\$tempPharPath, \$phpstanPharData);\n" .
               "    \n" .
               "    // Register cleanup\n" .
               "    register_shutdown_function(function () use (\$tempPharPath) {\n" .
               "        if (file_exists(\$tempPharPath)) {\n" .
               "            unlink(\$tempPharPath);\n" .
               "        }\n" .
               "    });\n" .
               "    \n" .
               "    // Build command to run extracted PHPStan PHAR directly\n" .
               "    \$phpBinary = PHP_BINARY;\n" .
               "    \$args = array_slice(\$argv, 1); // Remove script name\n" .
               "    \$command = escapeshellcmd(\$phpBinary) . ' ' . escapeshellarg(\$tempPharPath);\n" .
               "    \n" .
               "    foreach (\$args as \$arg) {\n" .
               "        \$command .= ' ' . escapeshellarg(\$arg);\n" .
               "    }\n" .
               "    \n" .
               "    // Execute PHPStan and pass through output\n" .
               "    \$descriptorspec = [\n" .
               "        0 => ['pipe', 'r'],  // stdin\n" .
               "        1 => ['pipe', 'w'],  // stdout\n" .
               "        2 => ['pipe', 'w']   // stderr\n" .
               "    ];\n" .
               "    \n" .
               "    \$process = proc_open(\$command, \$descriptorspec, \$pipes);\n" .
               "    \n" .
               "    if (is_resource(\$process)) {\n" .
               "        fclose(\$pipes[0]); // Close stdin\n" .
               "        \n" .
               "        \$output = stream_get_contents(\$pipes[1]);\n" .
               "        \$error = stream_get_contents(\$pipes[2]);\n" .
               "        \n" .
               "        fclose(\$pipes[1]);\n" .
               "        fclose(\$pipes[2]);\n" .
               "        \n" .
               "        \$exitCode = proc_close(\$process);\n" .
               "        \n" .
               "        // Output results\n" .
               "        echo \$output;\n" .
               "        if (!empty(\$error)) {\n" .
               "            fwrite(STDERR, \$error);\n" .
               "        }\n" .
               "        \n" .
               "        exit(\$exitCode);\n" .
               "    } else {\n" .
               "        throw new Exception('Failed to start PHPStan process');\n" .
               "    }\n" .
               "    \n" .
               "} catch (Throwable \$e) {\n" .
               "    fwrite(STDERR, \"PHPStan execution failed: \" . \$e->getMessage() . \"\\n\");\n" .
               "    exit(1);\n" .
               "}\n";
    }

    /**
     * Create robust PHPCS wrapper
     */
    private function createPhpcsWrapper(string $pharPath): string
    {
        return "#!/usr/bin/env php\n<?php\n" .
               "// Robust PHPCS wrapper for PHAR execution\n\n" .
               "// Suppress deprecation warnings from PHPCS itself\n" .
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
               "    // Include PHPCS entry point\n" .
               "    include_once 'phar://{$pharPath}/vendor/squizlabs/php_codesniffer/bin/phpcs';\n" .
               "} catch (Throwable \$e) {\n" .
               "    fwrite(STDERR, \"PHPCS execution failed: \" . \$e->getMessage() . \"\\n\");\n" .
               "    exit(255);\n" .
               "}\n";
    }

    /**
     * Create robust PhpMetrics wrapper
     */
    private function createPhpMetricsWrapper(string $pharPath): string
    {
        return "#!/usr/bin/env php\n<?php\n" .
               "// Robust PhpMetrics wrapper for PHAR execution\n\n" .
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

    /**
     * Create robust PHPCpd wrapper
     */
    private function createPhpcpdWrapper(string $pharPath): string
    {
        return "#!/usr/bin/env php\n<?php\n" .
               "// Robust PHPCpd wrapper for PHAR execution\n\n" .
               "// Load the main autoloader\n" .
               "require_once 'phar://{$pharPath}/vendor/autoload.php';\n\n" .
               "// Set up error handling\n" .
               "set_error_handler(function(\$severity, \$message, \$file, \$line) {\n" .
               "    if (error_reporting() & \$severity) {\n" .
               "        throw new ErrorException(\$message, 0, \$severity, \$file, \$line);\n" .
               "    }\n" .
               "});\n\n" .
               "try {\n" .
               "    // Include PHPCpd entry point\n" .
               "    include_once 'phar://{$pharPath}/vendor/sebastian/phpcpd/phpcpd';\n" .
               "} catch (Throwable \$e) {\n" .
               "    fwrite(STDERR, \"PHPCpd execution failed: \" . \$e->getMessage() . \"\\n\");\n" .
               "    exit(255);\n" .
               "}\n";
    }

    /**
     * Fallback method to fix autoloader paths in original content
     */
    private function fixAutoloaderPaths(string $content, string $pharPath): string
    {
        // Replace common autoloader path patterns
        $patterns = [
            "__DIR__ . '/../vendor/autoload.php'",
            "__DIR__ . '/../../autoload.php'",
            "__DIR__ . '/../../../autoload.php'",
            "__DIR__ . '/../autoload.php'"
        ];

        foreach ($patterns as $pattern) {
            $content = str_replace($pattern, "'phar://{$pharPath}/vendor/autoload.php'", $content);
        }

        return $content;
    }

    /**
     * Extract psalm config file from PHAR to a temporary location
     *
     * @param string $pharPath The PHAR file path
     */
    private function extractPhpStanConfig(string $pharPath): void
    {
        static $configExtracted = false;

        if ($configExtracted) {
            return;
        }

        $configPharPath = "phar://{$pharPath}/config/phpstan.neon";
        if (!file_exists($configPharPath)) {
            throw new \RuntimeException("PHPStan config not found in PHAR at {$configPharPath}");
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

    /**
     * Create robust PHPCBF wrapper
     *
     * @param string $pharPath Path to the PHAR file
     *
     * @return string The wrapper script content
     */
    private function _createPhpcbfWrapper(string $pharPath): string
    {
        return "#!/usr/bin/env php\n<?php\n" .
               "// Robust PHPCBF wrapper for PHAR execution\n\n" .
               "// Suppress deprecation warnings from PHPCBF itself\n" .
               "error_reporting(E_ALL & ~E_DEPRECATED);\n\n" .
               "// Load the main autoloader\n" .
               "require_once 'phar://{$pharPath}/vendor/autoload.php';\n\n" .
               "// Set up error handling for critical errors only\n" .
               "set_error_handler(function(\$severity, \$message, \$file, \$line) {\n" .
               "    if ((\$severity & E_ERROR) || (\$severity & E_PARSE) || " .
               "(\$severity & E_CORE_ERROR)) {\n" .
               "        throw new ErrorException(\$message, 0, \$severity, " .
               "\$file, \$line);\n" .
               "    }\n" .
               "    // Silently ignore deprecations and warnings\n" .
               "    return true;\n" .
               "});\n\n" .
               "try {\n" .
               "    // Include PHPCBF entry point\n" .
               "    include_once 'phar://{$pharPath}/vendor/squizlabs/" .
               "php_codesniffer/bin/phpcbf';\n" .
               "} catch (Throwable \$e) {\n" .
               "    \$msg = \"PHPCBF execution failed: \" . \$e->getMessage();\n" .
               "    fwrite(STDERR, \$msg . \"\\n\");\n" .
               "    exit(255);\n" .
               "}\n";
    }
}
