<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;
use Sentinel\Support\PhpStanConfigGenerator;

class PhpStanConfigGeneratorTest extends TestCase
{
    private PhpStanConfigGenerator $generator;
    private string $tempDir;
    private string $testProjectDir;

    protected function setUp(): void
    {
        $this->generator = new PhpStanConfigGenerator();
        $this->tempDir = sys_get_temp_dir() . '/sentinel-config-test-' . uniqid();
        mkdir($this->tempDir, 0755, true);
        
        // Create test project directory with required bootstrap files
        $this->testProjectDir = $this->tempDir . '/test-project';
        mkdir($this->testProjectDir, 0755, true);
        
        // Create Laravel bootstrap file
        mkdir($this->testProjectDir . '/bootstrap', 0755, true);
        file_put_contents($this->testProjectDir . '/bootstrap/app.php', '<?php return new App\Application;');
        file_put_contents(
            $this->testProjectDir . '/composer.lock',
            json_encode([
                'packages' => [
                    ['name' => 'laravel/framework', 'version' => 'v11.57.2'],
                ],
            ], JSON_PRETTY_PRINT)
        );
        mkdir($this->testProjectDir . '/vendor/laravel/framework/src/Illuminate/Foundation', 0755, true);
        file_put_contents(
            $this->testProjectDir . '/vendor/laravel/framework/src/Illuminate/Foundation/Application.php',
            '<?php'
        );
        
        // Create Symfony bootstrap file
        mkdir($this->testProjectDir . '/public', 0755, true);
        file_put_contents($this->testProjectDir . '/public/index.php', '<?php echo "Symfony";');
        
        // Create CodeIgniter bootstrap file
        file_put_contents($this->testProjectDir . '/public/index.php', '<?php echo "CodeIgniter";');
        
        // Create CakePHP bootstrap file
        mkdir($this->testProjectDir . '/webroot', 0755, true);
        file_put_contents($this->testProjectDir . '/webroot/index.php', '<?php echo "CakePHP";');
        
        // Create Laminas bootstrap file (reuse public/index.php)
        
        // Create Yii bootstrap file
        mkdir($this->testProjectDir . '/web', 0755, true);
        file_put_contents($this->testProjectDir . '/web/index.php', '<?php echo "Yii";');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testGenerateLaravelConfig(): void
    {
        $result = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);
        
        $this->assertNotNull($result['configPath']);
        $this->assertFileExists($result['configPath']);
        
        $content = file_get_contents($result['configPath']);
        $this->assertStringContainsString('larastan/larastan/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateSymfonyConfig(): void
    {
        $result = $this->generator->generate('symfony', $this->tempDir, $this->testProjectDir);
        
        $this->assertNotNull($result['configPath']);
        $this->assertFileExists($result['configPath']);
        
        $content = file_get_contents($result['configPath']);
        $this->assertStringContainsString('phpstan/phpstan-symfony/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateCodeIgniterConfig(): void
    {
        $result = $this->generator->generate('codeigniter', $this->tempDir, $this->testProjectDir);
        
        $this->assertNotNull($result['configPath']);
        $this->assertFileExists($result['configPath']);
        
        $content = file_get_contents($result['configPath']);
        $this->assertStringContainsString('codeigniter/phpstan-codeigniter/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateCakePHPConfig(): void
    {
        $result = $this->generator->generate('cakephp', $this->tempDir, $this->testProjectDir);
        
        $this->assertNotNull($result['configPath']);
        $this->assertFileExists($result['configPath']);
        
        $content = file_get_contents($result['configPath']);
        $this->assertStringContainsString('phungduckien/phpstan-cakephp/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateLaminasConfig(): void
    {
        $result = $this->generator->generate('laminas', $this->tempDir, $this->testProjectDir);
        
        $this->assertNotNull($result['configPath']);
        $this->assertFileExists($result['configPath']);
        
        $content = file_get_contents($result['configPath']);
        $this->assertStringContainsString('slam/phpstan-laminas-framework/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testGenerateYiiConfig(): void
    {
        $result = $this->generator->generate('yii', $this->tempDir, $this->testProjectDir);
        
        $this->assertNotNull($result['configPath']);
        $this->assertFileExists($result['configPath']);
        
        $content = file_get_contents($result['configPath']);
        $this->assertStringContainsString('proget-hq/phpstan-yii2/extension.neon', $content);
        $this->assertStringContainsString('tmpDir:', $content);
    }

    public function testSymfonyConfigSkipsDirectoriesThatDoNotExist(): void
    {
        mkdir($this->testProjectDir . '/src', 0755, true);

        $result = $this->generator->generate('symfony', $this->tempDir, $this->testProjectDir);
        $content = (string) file_get_contents((string) $result['configPath']);

        $this->assertStringContainsString(
            json_encode(realpath($this->testProjectDir . '/src'), JSON_UNESCAPED_SLASHES),
            $content
        );
        $this->assertStringNotContainsString('/templates', $content);
        $this->assertStringNotContainsString('scanDirectories:', $content);
        $this->assertStringContainsString('bootstrapFiles:', $content);
    }

    public function testGenerateUnsupportedFramework(): void
    {
        $result = $this->generator->generate('unsupported', $this->tempDir, $this->testProjectDir);
        
        $this->assertNull($result['configPath']);
    }

    public function testLaravelUsesLockedVersionRegardlessOfDeclaredConstraint(): void
    {
        file_put_contents(
            $this->testProjectDir . '/composer.json',
            json_encode(['require' => ['laravel/framework' => '^11.0']])
        );
        $first = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);

        file_put_contents(
            $this->testProjectDir . '/composer.json',
            json_encode(['require' => ['laravel/framework' => '^11.57.2']])
        );
        $second = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);

        foreach ([$first, $second] as $result) {
            $this->assertFalse($result['fallback']);
            $this->assertNull($result['warning']);
            $this->assertStringContainsString(
                'larastan/larastan/extension.neon',
                (string) file_get_contents((string) $result['configPath'])
            );
        }
    }

    public function testLaravelWithoutInstalledVersionFallsBackInsteadOfUsingConstraint(): void
    {
        unlink($this->testProjectDir . '/composer.lock');
        file_put_contents(
            $this->testProjectDir . '/composer.json',
            json_encode(['require' => ['laravel/framework' => '^11.57.2']])
        );

        $result = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);

        $this->assertTrue($result['fallback']);
        $this->assertStringContainsString('composer.json constraint is not treated as an installed version', (string) $result['warning']);
        $this->assertStringNotContainsString(
            'larastan/larastan/extension.neon',
            (string) file_get_contents((string) $result['configPath'])
        );
    }

    public function testUnsupportedInstalledLaravelVersionFallsBackClearly(): void
    {
        file_put_contents(
            $this->testProjectDir . '/composer.lock',
            json_encode(['packages' => [['name' => 'laravel/framework', 'version' => 'v12.1.0']]], JSON_PRETTY_PRINT)
        );

        $result = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);

        $this->assertTrue($result['fallback']);
        $this->assertStringContainsString('bundled Larastan 2.11 supports only', (string) $result['warning']);
        $this->assertStringContainsString('Laravel-specific analysis was not run', (string) $result['warning']);
    }

    public function testLaravelWithoutInstalledTargetVendorFallsBackClearly(): void
    {
        unlink($this->testProjectDir . '/vendor/laravel/framework/src/Illuminate/Foundation/Application.php');

        $result = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);

        $this->assertTrue($result['fallback']);
        $this->assertStringContainsString('not installed in the target vendor directory', (string) $result['warning']);
        $this->assertStringContainsString('Laravel-specific analysis was not run', (string) $result['warning']);
    }

    public function testInconsistentLaravelVersionMetadataFallsBackExplicitly(): void
    {
        mkdir($this->testProjectDir . '/vendor/composer', 0755, true);
        file_put_contents(
            $this->testProjectDir . '/vendor/composer/installed.json',
            json_encode([
                'packages' => [
                    ['name' => 'laravel/framework', 'version' => 'v10.48.28'],
                ],
            ], JSON_PRETTY_PRINT)
        );

        $result = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);

        $this->assertTrue($result['fallback']);
        $this->assertStringContainsString('version metadata is inconsistent', (string) $result['warning']);
        $this->assertStringContainsString('11.57.2', (string) $result['warning']);
        $this->assertStringContainsString('10.48.28', (string) $result['warning']);
    }

    public function testConfigFileHasCorrectStructure(): void
    {
        $result = $this->generator->generate('laravel', $this->tempDir, $this->testProjectDir);
        
        $content = file_get_contents($result['configPath']);
        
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
