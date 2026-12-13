<?php

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\AnalysisService;
use Sentinel\Utils\FileCacheManager;
use Sentinel\Utils\AnalysisStatus;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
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

    public function testNoCacheWritesAreDisabled(): void
    {
        $projectRoot = dirname(__DIR__, 2);
        $service = new AnalysisService($projectRoot);
        $service->setCacheWritesEnabled(false);

        $cacheManager = new FileCacheManager($this->testProjectRoot);
        $output = new BufferedOutput();
        $io = new SymfonyStyle($this->createInput(), $output);

        $result = $service->runPhpcsAnalysis(
            $io,
            $projectRoot . '/tests/fixtures/fixable_autofix.php',
            $this->createInput(),
            $cacheManager
        );

        $this->assertSame(AnalysisStatus::SUCCESS, $result['status']);
        $this->assertSame([], glob($cacheManager->getCacheDir() . '/*.json') ?: []);
    }

    public function testSecurityAnalysisIsExplicitlyUnavailable(): void
    {
        $service = new AnalysisService(dirname(__DIR__, 2));
        $output = new BufferedOutput();
        $input = $this->createInput();
        $io = new SymfonyStyle($input, $output);
        $cacheManager = new FileCacheManager($this->testProjectRoot);

        $result = $service->runSecurityAnalysis($io, $this->testProjectRoot, $input, $cacheManager);

        $this->assertSame(AnalysisStatus::UNAVAILABLE, $result['status']);
        $this->assertFalse($result['available']);
        $this->assertSame(0, $result['total_issues']);
        $this->assertStringContainsString('not implemented', (string) $result['error']);
    }

    private function createInput(): ArrayInput
    {
        return new ArrayInput(
            [
                '--standard' => 'PSR12',
                '--timeout' => 60,
            ],
            new InputDefinition([
                new InputOption('standard', 's', InputOption::VALUE_REQUIRED, '', 'PSR12'),
                new InputOption('ignore', 'i', InputOption::VALUE_REQUIRED, '', null),
                new InputOption('timeout', 't', InputOption::VALUE_REQUIRED, '', 300),
            ])
        );
    }
}
