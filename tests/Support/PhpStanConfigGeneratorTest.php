<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;
use Sentinel\Support\PhpStanConfigGenerator;

class PhpStanConfigGeneratorTest extends TestCase
{
    private PhpStanConfigGenerator $generator;
    private string $tempDir;

    protected function setUp(): void
    {
        $this->generator = new PhpStanConfigGenerator();
        $this->tempDir = sys_get_temp_dir() . '/sentinel-config-test-' . uniqid();
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testGenerateLaravelConfig(): void
    {
        $configPath = $this->generator->generate('laravel', $this->tempDir);
        
        $this->assertNotNull($configPath);
        $this->assertFileExists($configPath);
        
        $content = file_get_contents($configPath);
        $this->assertStringContainsString('larastan/larastan/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateSymfonyConfig(): void
    {
        $configPath = $this->generator->generate('symfony', $this->tempDir);
        
        $this->assertNotNull($configPath);
        $this->assertFileExists($configPath);
        
        $content = file_get_contents($configPath);
        $this->assertStringContainsString('phpstan/phpstan-symfony/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateCodeIgniterConfig(): void
    {
        $configPath = $this->generator->generate('codeigniter', $this->tempDir);
        
        $this->assertNotNull($configPath);
        $this->assertFileExists($configPath);
        
        $content = file_get_contents($configPath);
        $this->assertStringContainsString('codeigniter/phpstan-codeigniter/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateCakePHPConfig(): void
    {
        $configPath = $this->generator->generate('cakephp', $this->tempDir);
        
        $this->assertNotNull($configPath);
        $this->assertFileExists($configPath);
        
        $content = file_get_contents($configPath);
        $this->assertStringContainsString('phungduckien/phpstan-cakephp/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateLaminasConfig(): void
    {
        $configPath = $this->generator->generate('laminas', $this->tempDir);
        
        $this->assertNotNull($configPath);
        $this->assertFileExists($configPath);
        
        $content = file_get_contents($configPath);
        $this->assertStringContainsString('slam/phpstan-laminas-framework/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateYiiConfig(): void
    {
        $configPath = $this->generator->generate('yii', $this->tempDir);
        
        $this->assertNotNull($configPath);
        $this->assertFileExists($configPath);
        
        $content = file_get_contents($configPath);
        $this->assertStringContainsString('proget-hq/phpstan-yii2/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateUnsupportedFramework(): void
    {
        $configPath = $this->generator->generate('unsupported', $this->tempDir);
        
        $this->assertNull($configPath);
    }

    public function testConfigFileHasCorrectStructure(): void
    {
        $configPath = $this->generator->generate('laravel', $this->tempDir);
        
        $content = file_get_contents($configPath);
        
        // Should contain parameters section
        $this->assertStringContainsString('parameters:', $content);
        
        // Should contain includes section
        $this->assertStringContainsString('includes:', $content);
        
        // Should contain tmpDir configuration
        $this->assertStringContainsString('tmpDir:', $content);
        
        // Should contain the framework extension
        $this->assertStringContainsString('larastan/larastan/extension.neon', $content);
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
}
