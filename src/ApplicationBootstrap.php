<?php

namespace Sentinel;

use Symfony\Component\Console\Application;
use Sentinel\Command\AnalyzeCommand;
use Sentinel\Command\AutofixCommand;
use Sentinel\Command\CacheCommand;
use Sentinel\Command\CustomRulesCommand;
use Sentinel\Command\DependenciesCommand;
use Sentinel\Utils\Container;
use Sentinel\Utils\ServiceProvider;
use Sentinel\Utils\ErrorHandler;
use Sentinel\Utils\ConfigManager;

/**
 * Bootstrap class for Sentinel AI Application
 * Handles application initialization and dependency injection setup
 */
class ApplicationBootstrap
{
    private Container $container;
    private string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
        $this->container = ServiceProvider::getConfiguredContainer($projectRoot);
    }

    /**
     * Create and configure the console application
     */
    public function createApplication(): Application
    {
        $app = new Application('Sentinel AI', $this->getVersion());
        $app->setAutoExit(false);

        // Set error handler for the application
        $errorHandler = $this->container->get(ErrorHandler::class);
        $this->setupErrorHandling($app, $errorHandler);

        // Register commands with dependency injection
        $this->registerCommands($app);

        return $app;
    }

    /**
     * Register all application commands
     */
    private function registerCommands(Application $app): void
    {
        // Create commands with injected dependencies
        $commands = [
            new AnalyzeCommand($this->container),
            new AutofixCommand($this->container),
            new CacheCommand($this->container),
            new CustomRulesCommand($this->container),
            new DependenciesCommand($this->container),
        ];

        foreach ($commands as $command) {
            $app->add($command);
        }
    }

    /**
     * Setup error handling for the application
     */
    private function setupErrorHandling(Application $app, ErrorHandler $errorHandler): void
    {
        // Register error handler for uncaught exceptions
        set_exception_handler(function (\Throwable $exception) use ($errorHandler) {
            $errorHandler->handleException($exception);

            // In CLI mode, still show the error to the user
            if (php_sapi_name() === 'cli') {
                fprintf(STDERR, "Error: %s\n", $exception->getMessage());
                if ($errorHandler->isDebugMode()) {
                    fprintf(STDERR, "File: %s:%d\n", $exception->getFile(), $exception->getLine());
                    fprintf(STDERR, "Stack trace:\n%s\n", $exception->getTraceAsString());
                }
            }
        });

        // Register error handler for PHP errors
        set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) use ($errorHandler) {
            // Convert PHP errors to exceptions for consistent handling
            if (error_reporting() & $errno) {
                $errorHandler->logError("PHP Error: {$errstr}", [
                    'errno' => $errno,
                    'file' => $errfile,
                    'line' => $errline
                ]);
            }
            return false; // Let PHP's normal error handler run as well
        });
    }

    /**
     * Get application version
     */
    private function getVersion(): string
    {
        // Try to read version from composer.json
        $composerFile = $this->projectRoot . '/composer.json';
        if (file_exists($composerFile)) {
            $composer = json_decode(file_get_contents($composerFile), true);
            if (isset($composer['version'])) {
                return $composer['version'];
            }
        }

        // Try to get version from git
        if (is_dir($this->projectRoot . '/.git')) {
            $gitProcess = new \Symfony\Component\Process\Process(['git', 'describe', '--tags', '--abbrev=0'], $this->projectRoot);
            $gitProcess->run();

            if ($gitProcess->isSuccessful()) {
                return trim($gitProcess->getOutput());
            }
        }

        return '1.0.0-dev';
    }

    /**
     * Get the dependency injection container
     */
    public function getContainer(): Container
    {
        return $this->container;
    }

    /**
     * Run the application with proper error handling
     */
    public function run(array $argv = null): int
    {
        try {
            $application = $this->createApplication();

            // Log application start
            $errorHandler = $this->container->get(ErrorHandler::class);
            $errorHandler->logInfo('Sentinel AI application started', [
                'version' => $application->getVersion(),
                'php_version' => PHP_VERSION,
                'arguments' => $argv ?? $_SERVER['argv'] ?? []
            ]);

            return $application->run();
        } catch (\Throwable $exception) {
            $errorHandler = $this->container->get(ErrorHandler::class);
            $errorHandler->handleException($exception);

            // Return appropriate exit code
            return $exception->getCode() ?: 1;
        }
    }

    /**
     * Initialize application directories
     */
    public function initializeDirectories(): void
    {
        $directories = [
            '.sentinel',
            '.sentinel/cache',
            '.sentinel/logs',
            '.sentinel/reports',
            '.sentinel/config'
        ];

        foreach ($directories as $dir) {
            $fullPath = $this->projectRoot . '/' . $dir;
            if (!is_dir($fullPath)) {
                mkdir($fullPath, 0755, true);
            }
        }
    }

    /**
     * Check system requirements
     */
    public function checkRequirements(): array
    {
        $requirements = [];

        // Check PHP version
        $requirements['php_version'] = [
            'required' => '8.2.0',
            'current' => PHP_VERSION,
            'satisfied' => version_compare(PHP_VERSION, '8.2.0', '>=')
        ];

        // Check required extensions
        $requiredExtensions = ['json', 'mbstring', 'pcre'];
        foreach ($requiredExtensions as $extension) {
            $requirements['extensions'][$extension] = [
                'required' => true,
                'current' => extension_loaded($extension),
                'satisfied' => extension_loaded($extension)
            ];
        }

        // Check composer installation
        $requirements['composer'] = [
            'required' => true,
            'current' => file_exists($this->projectRoot . '/vendor/autoload.php'),
            'satisfied' => file_exists($this->projectRoot . '/vendor/autoload.php')
        ];

        return $requirements;
    }
}
