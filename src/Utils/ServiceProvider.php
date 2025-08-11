<?php

namespace Sentinel\Utils;

/**
 * Service Provider for registering application services
 * Implements a centralized way to configure dependency injection
 */
class ServiceProvider
{
    /**
     * Register all application services in the container
     */
    public static function register(Container $container, string $projectRoot): void
    {
        // Register core services
        self::registerCoreServices($container, $projectRoot);
        
        // Register runners
        self::registerRunners($container, $projectRoot);
        
        // Register utils
        self::registerUtils($container, $projectRoot);
    }

    /**
     * Register core application services
     */
    private static function registerCoreServices(Container $container, string $projectRoot): void
    {
        // Register project root as a configuration value
        $container->instance('project.root', $projectRoot);

        // Register configuration manager
        $container->singleton(ConfigManager::class, function (Container $c) {
            return new ConfigManager($c->get('project.root'));
        });

        // Register error handler
        $container->singleton(ErrorHandler::class, function (Container $c) {
            $config = $c->get(ConfigManager::class);
            $debugMode = $config->get('app.debug', false);
            return new ErrorHandler($c->get('project.root'), $debugMode);
        });

        // Register cache manager
        $container->singleton(FileCacheManager::class, function (Container $c) {
            return new FileCacheManager($c->get('project.root'));
        });

        // Register analysis service
        $container->singleton(AnalysisService::class, function (Container $c) {
            return new AnalysisService($c->get('project.root'));
        });

        // Register HTML report generator (factory-based since it needs runtime parameters)
        $container->transient(HtmlReportGenerator::class, function (Container $c) {
            // This will be created with runtime parameters when needed
            return new HtmlReportGenerator('Sentinel AI', '/tmp');
        });

        // Register custom rule manager
        $container->singleton(CustomRuleManager::class, function (Container $c) {
            return new CustomRuleManager($c->get('project.root'));
        });
    }

    /**
     * Register analysis runners
     */
    private static function registerRunners(Container $container, string $projectRoot): void
    {
        // All runners are transient as they may have different configurations per run
        $container->transient(\Sentinel\Runner\PhpcsRunner::class, function (Container $c) {
            return new \Sentinel\Runner\PhpcsRunner($c->get('project.root'));
        });

        $container->transient(\Sentinel\Runner\PsalmRunner::class, function (Container $c) {
            return new \Sentinel\Runner\PsalmRunner($c->get('project.root'));
        });

        $container->transient(\Sentinel\Runner\PhpMetricsRunner::class, function (Container $c) {
            return new \Sentinel\Runner\PhpMetricsRunner($c->get('project.root'));
        });

        $container->transient(\Sentinel\Runner\PhpcpdRunner::class, function (Container $c) {
            return new \Sentinel\Runner\PhpcpdRunner();
        });

        $container->transient(\Sentinel\Runner\SecurityVulnerabilityRunner::class, function (Container $c) {
            return new \Sentinel\Runner\SecurityVulnerabilityRunner($c->get('project.root'));
        });

        $container->transient(\Sentinel\Runner\ArchitectureAnalyzerRunner::class, function (Container $c) {
            return new \Sentinel\Runner\ArchitectureAnalyzerRunner($c->get('project.root'));
        });
    }

    /**
     * Register utility services
     */
    private static function registerUtils(Container $container, string $projectRoot): void
    {
        // Process builder can be shared
        $container->singleton(ProcessBuilder::class, function () {
            return new ProcessBuilder();
        });
    }

    /**
     * Get a configured container with all services registered
     */
    public static function getConfiguredContainer(string $projectRoot): Container
    {
        $container = new Container();
        self::register($container, $projectRoot);
        return $container;
    }
}
