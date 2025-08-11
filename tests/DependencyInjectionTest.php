<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\Container;
use Sentinel\Utils\ServiceProvider;
use Sentinel\Utils\ConfigManager;
use Sentinel\Utils\ErrorHandler;
use Sentinel\Utils\AnalysisService;
use Sentinel\Utils\FileCacheManager;

/**
 * Test suite to validate our dependency injection implementation
 */
class DependencyInjectionTest extends TestCase
{
    private Container $container;
    private string $projectRoot;
    
    protected function setUp(): void
    {
        $this->projectRoot = dirname(__DIR__);
        $this->container = ServiceProvider::getConfiguredContainer($this->projectRoot);
    }
    
    public function testContainerBasics(): void
    {
        // Test that container exists and has basic functionality
        $this->assertTrue($this->container->has('project.root'));
        
        $projectRoot = $this->container->get('project.root');
        $this->assertIsString($projectRoot);
        $this->assertTrue(is_dir($projectRoot));
        $this->assertEquals($this->projectRoot, $projectRoot);
    }
    
    public function testServiceResolution(): void
    {
        $configManager = $this->container->get(ConfigManager::class);
        $errorHandler = $this->container->get(ErrorHandler::class);
        $cacheManager = $this->container->get(FileCacheManager::class);
        $analysisService = $this->container->get(AnalysisService::class);
        
        $this->assertInstanceOf(ConfigManager::class, $configManager);
        $this->assertInstanceOf(ErrorHandler::class, $errorHandler);
        $this->assertInstanceOf(FileCacheManager::class, $cacheManager);
        $this->assertInstanceOf(AnalysisService::class, $analysisService);
    }
    
    public function testSingletonBehavior(): void
    {
        $config1 = $this->container->get(ConfigManager::class);
        $config2 = $this->container->get(ConfigManager::class);
        
        $this->assertSame($config1, $config2, 'ConfigManager should be a singleton');
        $this->assertIsObject($config1);
        $this->assertIsObject($config2);
    }
    
    public function testConfigManager(): void
    {
        $configManager = $this->container->get(ConfigManager::class);
        
        // Test default config values
        $this->assertTrue($configManager->get('cache.enabled'));
        $this->assertEquals('PSR12', $configManager->get('phpcs.standard'));
        $this->assertEquals('default_value', $configManager->get('non.existent', 'default_value'));
        $this->assertTrue($configManager->has('cache.enabled'));
        $this->assertFalse($configManager->has('non.existent'));
    }
    
    public function testErrorHandler(): void
    {
        $errorHandler = $this->container->get(ErrorHandler::class);
        
        $this->assertInstanceOf(ErrorHandler::class, $errorHandler);
        $this->assertTrue(method_exists($errorHandler, 'getLogger'));
        $this->assertTrue(method_exists($errorHandler, 'logInfo'));
        $this->assertTrue(method_exists($errorHandler, 'logError'));
        
        // Test that logging doesn't throw exceptions
        $errorHandler->logInfo('Test log message', ['test' => true]);
        $this->assertTrue(true); // If we get here, logging worked
    }
    
    public function testAnalysisService(): void
    {
        $analysisService = $this->container->get(AnalysisService::class);
        
        $this->assertInstanceOf(AnalysisService::class, $analysisService);
        $this->assertTrue(method_exists($analysisService, 'runPhpcsAnalysis'));
        $this->assertTrue(method_exists($analysisService, 'runPsalmAnalysis'));
        $this->assertTrue(method_exists($analysisService, 'runSecurityAnalysis'));
        $this->assertTrue(method_exists($analysisService, 'runArchitectureAnalysis'));
    }
    
    public function testServiceLifecycles(): void
    {
        // Test that transient services create new instances
        $runner1 = $this->container->get(\Sentinel\Runner\PhpcsRunner::class);
        $runner2 = $this->container->get(\Sentinel\Runner\PhpcsRunner::class);
        
        // Runners should be transient (new instances each time)
        $this->assertNotSame($runner1, $runner2, 'Runners should be transient services');
        
        // But core services should be singletons
        $cache1 = $this->container->get(FileCacheManager::class);
        $cache2 = $this->container->get(FileCacheManager::class);
        
        $this->assertSame($cache1, $cache2, 'Core services should be singletons');
    }
}
