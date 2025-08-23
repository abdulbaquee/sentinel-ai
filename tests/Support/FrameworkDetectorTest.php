<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;
use Sentinel\Support\FrameworkDetector;

class FrameworkDetectorTest extends TestCase
{
    private FrameworkDetector $detector;
    private string $tempDir;

    protected function setUp(): void
    {
        $this->detector = new FrameworkDetector();
        $this->tempDir = sys_get_temp_dir() . '/sentinel-framework-test-' . uniqid();
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testDetectLaravel(): void
    {
        // Create Laravel-like structure
        mkdir($this->tempDir . '/bootstrap', 0755, true);
        file_put_contents($this->tempDir . '/artisan', '<?php echo "Laravel";');
        file_put_contents($this->tempDir . '/composer.json', '{"name": "laravel/laravel"}');

        $result = $this->detector->detect($this->tempDir);
        $this->assertEquals('laravel', $result);
    }

    public function testDetectSymfony(): void
    {
        // Create Symfony-like structure
        mkdir($this->tempDir . '/bin', 0755, true);
        mkdir($this->tempDir . '/config', 0755, true);
        file_put_contents($this->tempDir . '/bin/console', '<?php echo "Symfony";');
        file_put_contents($this->tempDir . '/composer.json', '{"name": "symfony/symfony"}');

        $result = $this->detector->detect($this->tempDir);
        $this->assertEquals('symfony', $result);
    }

    public function testDetectCodeIgniter(): void
    {
        // Create CodeIgniter-like structure
        file_put_contents($this->tempDir . '/spark', '#!/usr/bin/env php');
        file_put_contents($this->tempDir . '/composer.json', '{"name": "codeigniter/framework"}');

        $result = $this->detector->detect($this->tempDir);
        $this->assertEquals('codeigniter', $result);
    }

    public function testDetectCakePHP(): void
    {
        // Create CakePHP-like structure
        mkdir($this->tempDir . '/bin', 0755, true);
        mkdir($this->tempDir . '/config/Migrations', 0755, true);
        file_put_contents($this->tempDir . '/bin/cake.php', '<?php echo "CakePHP";');
        file_put_contents($this->tempDir . '/composer.json', '{"name": "cakephp/app"}');

        $result = $this->detector->detect($this->tempDir);
        $this->assertEquals('cakephp', $result);
    }

    public function testDetectLaminas(): void
    {
        // Create Laminas-like structure
        mkdir($this->tempDir . '/public', 0755, true);
        mkdir($this->tempDir . '/config/autoload', 0755, true);
        file_put_contents($this->tempDir . '/public/index.php', '<?php echo "Laminas";');
        file_put_contents($this->tempDir . '/composer.json', '{"require": {"laminas/laminas-mvc": "^3.0"}}');

        $result = $this->detector->detect($this->tempDir);
        $this->assertEquals('laminas', $result);
    }

    public function testDetectYii(): void
    {
        // Create Yii-like structure
        file_put_contents($this->tempDir . '/yii', '#!/usr/bin/env php');
        file_put_contents($this->tempDir . '/composer.json', '{"name": "yiisoft/yii2"}');

        $result = $this->detector->detect($this->tempDir);
        $this->assertEquals('yii', $result);
    }

    public function testDetectNoFramework(): void
    {
        // Create a generic PHP project structure
        file_put_contents($this->tempDir . '/composer.json', '{"name": "generic/php-project"}');
        file_put_contents($this->tempDir . '/index.php', '<?php echo "Hello World";');

        $result = $this->detector->detect($this->tempDir);
        $this->assertNull($result);
    }

    public function testDetectWithNonExistentPath(): void
    {
        $result = $this->detector->detect('/non/existent/path');
        $this->assertNull($result);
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
