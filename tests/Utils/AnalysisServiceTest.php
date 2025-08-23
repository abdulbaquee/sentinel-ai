<?php

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\AnalysisService;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Test cases for AnalysisService utility class
 */
class AnalysisServiceTest extends TestCase
{
    private string $testProjectRoot;
    private AnalysisService $analysisService;

    protected function setUp(): void
    {
        $this->testProjectRoot = sys_get_temp_dir() . '/sentinel-test-' . uniqid();
        mkdir($this->testProjectRoot, 0755, true);
        
        $this->analysisService = new AnalysisService($this->testProjectRoot);
    }

    protected function tearDown(): void
    {
        // Clean up test directory
        $this->removeDirectory($this->testProjectRoot);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $fileinfo) {
            $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
            $todo($fileinfo->getRealPath());
        }

        rmdir($dir);
    }

    /**
     * Test that constructor properly sets project root
     */
    public function testConstructorSetsProjectRoot(): void
    {
        $projectRoot = '/test/project/root';
        $service = new AnalysisService($projectRoot);
        
        // Use reflection to check that the project root was set
        $reflection = new \ReflectionClass($service);
        $property = $reflection->getProperty('projectRoot');
        $property->setAccessible(true);
        
        $this->assertEquals($projectRoot, $property->getValue($service));
    }

    /**
     * Test that AnalysisService can be instantiated with valid project root
     */
    public function testServiceInstantiationWithValidRoot(): void
    {
        $service = new AnalysisService($this->testProjectRoot);
        $this->assertInstanceOf(AnalysisService::class, $service);
    }

    /**
     * Test that service has all expected public methods for analysis tools
     */
    public function testServiceHasExpectedPublicMethods(): void
    {
        $reflection = new \ReflectionClass($this->analysisService);
        
        $expectedMethods = [
            'runPhpcsAnalysis',
            'runPhpStanAnalysis', 
            'runPhpMetricsAnalysis',
            'runPhpcpdAnalysis',
            'runSecurityAnalysis',
            'runCustomRulesAnalysis',
            'runArchitectureAnalysis'
        ];
        
        foreach ($expectedMethods as $method) {
            $this->assertTrue(
                $reflection->hasMethod($method),
                "AnalysisService should have method: {$method}"
            );
            
            $methodReflection = $reflection->getMethod($method);
            $this->assertTrue(
                $methodReflection->isPublic(),
                "Method {$method} should be public"
            );
        }
    }

    /**
     * Test removeProjectRoot helper method functionality
     */
    public function testRemoveProjectRoot(): void
    {
        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('removeProjectRoot');
        $method->setAccessible(true);

        // Test with absolute path containing project root
        $absolutePath = $this->testProjectRoot . '/src/Command/AnalyzeCommand.php';
        $result = $method->invoke($this->analysisService, $absolutePath);
        $this->assertEquals('src/Command/AnalyzeCommand.php', $result);

        // Test with relative path
        $relativePath = 'src/Utils/FileHelper.php';
        $result = $method->invoke($this->analysisService, $relativePath);
        $this->assertEquals('src/Utils/FileHelper.php', $result);

        // Test with just filename
        $filename = 'test.php';
        $result = $method->invoke($this->analysisService, $filename);
        $this->assertEquals('test.php', $result);
    }

    /**
     * Test that service uses proper traits
     */
    public function testServiceUsesRequiredTraits(): void
    {
        $reflection = new \ReflectionClass($this->analysisService);
        $traits = $reflection->getTraitNames();
        
        $expectedTraits = [
            'Sentinel\Utils\JsonUtilsTrait',
            'Sentinel\Utils\ProjectRootTrait',
            'Sentinel\Utils\InputOptionsTrait'
        ];
        
        foreach ($expectedTraits as $trait) {
            $this->assertContains(
                $trait,
                $traits,
                "AnalysisService should use trait: {$trait}"
            );
        }
    }

    /**
     * Test analysis methods have correct signatures
     */
    public function testAnalysisMethodsHaveCorrectSignatures(): void
    {
        $reflection = new \ReflectionClass($this->analysisService);
        
        // Test runPhpcsAnalysis method signature
        $phpcsMethod = $reflection->getMethod('runPhpcsAnalysis');
        $parameters = $phpcsMethod->getParameters();
        
        $this->assertCount(4, $parameters);
        $this->assertEquals('io', $parameters[0]->getName());
        $this->assertEquals('realpath', $parameters[1]->getName());
        $this->assertEquals('input', $parameters[2]->getName());
        $this->assertEquals('cacheManager', $parameters[3]->getName());
        
        // Test runPhpStanAnalysis method signature  
        $phpstanMethod = $reflection->getMethod('runPhpStanAnalysis');
        $parameters = $phpstanMethod->getParameters();
        
        $this->assertCount(5, $parameters);
        $this->assertEquals('io', $parameters[0]->getName());
        $this->assertEquals('realpath', $parameters[1]->getName());
        $this->assertEquals('input', $parameters[2]->getName());
        $this->assertEquals('cacheManager', $parameters[3]->getName());
        $this->assertEquals('framework', $parameters[4]->getName());
    }
}
