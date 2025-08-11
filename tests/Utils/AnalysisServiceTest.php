<?php

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\AnalysisService;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Process;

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

    public function testParsePsalmOutputWithAnsiCodes(): void
    {
        $psalmOutput = "[0;31mERROR[0m: MixedAssignment - ]8;;file:///path/to/src/Command/AnalyzeCommand.php#L216\\src/Command/[1;31mAnalyzeCommand.php:216:21[0m]8;;\\  - Unable to determine the type that \$securityResults is being assigned to (see https://psalm.dev/032)
[0;33mWARNING[0m: MixedArgument - ]8;;file:///path/to/src/Utils/FileHelper.php#L45\\src/Utils/[1;33mFileHelper.php:45:13[0m]8;;\\  - Argument 1 of count cannot be mixed (see https://psalm.dev/030)";

        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('parsePsalmOutput');
        $method->setAccessible(true);

        $result = $method->invoke($this->analysisService, $psalmOutput);

        $this->assertCount(2, $result);

        // Check first error
        $this->assertEquals('src/Command/AnalyzeCommand.php', $result[0]['file']);
        $this->assertEquals(216, $result[0]['line']);
        $this->assertEquals(21, $result[0]['column']);
        $this->assertEquals('error', $result[0]['severity']);
        $this->assertEquals('MixedAssignment', $result[0]['type']);
        $this->assertStringContainsString('Unable to determine the type', $result[0]['message']);
        $this->assertStringNotContainsString('psalm.dev', $result[0]['message']);

        // Check warning
        $this->assertEquals('src/Utils/FileHelper.php', $result[1]['file']);
        $this->assertEquals(45, $result[1]['line']);
        $this->assertEquals(13, $result[1]['column']);
        $this->assertEquals('warning', $result[1]['severity']);
        $this->assertEquals('MixedArgument', $result[1]['type']);
    }

    public function testParsePsalmOutputWithRealFormat(): void
    {
        $psalmOutput = "ERROR: MixedAssignment - src/Command/AnalyzeCommand.php:216:21 - Unable to determine the type that \$securityResults is being assigned to (see https://psalm.dev/032)
ERROR: MixedArrayAccess - src/Command/AnalyzeCommand.php:228:17 - Cannot access array value on mixed variable \$securityResults (see https://psalm.dev/051)
WARNING: MixedArgument - src/Utils/FileHelper.php:45:13 - Argument 1 of count cannot be mixed (see https://psalm.dev/030)";

        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('parsePsalmOutput');
        $method->setAccessible(true);

        $result = $method->invoke($this->analysisService, $psalmOutput);

        $this->assertCount(3, $result);

        // Check first error
        $this->assertEquals('src/Command/AnalyzeCommand.php', $result[0]['file']);
        $this->assertEquals(216, $result[0]['line']);
        $this->assertEquals(21, $result[0]['column']);
        $this->assertEquals('error', $result[0]['severity']);
        $this->assertEquals('MixedAssignment', $result[0]['type']);
        $this->assertStringContainsString('Unable to determine the type', $result[0]['message']);
        $this->assertStringNotContainsString('psalm.dev', $result[0]['message']);

        // Check second error
        $this->assertEquals('src/Command/AnalyzeCommand.php', $result[1]['file']);
        $this->assertEquals(228, $result[1]['line']);
        $this->assertEquals(17, $result[1]['column']);
        $this->assertEquals('error', $result[1]['severity']);
        $this->assertEquals('MixedArrayAccess', $result[1]['type']);

        // Check warning
        $this->assertEquals('src/Utils/FileHelper.php', $result[2]['file']);
        $this->assertEquals(45, $result[2]['line']);
        $this->assertEquals(13, $result[2]['column']);
        $this->assertEquals('warning', $result[2]['severity']);
        $this->assertEquals('MixedArgument', $result[2]['type']);
    }

    public function testParsePsalmOutputWithMultiLineError(): void
    {
        $psalmOutput = "ERROR: MixedAssignment -
src/Command/Analy
zeCommand.php:216:21 - Unable to determine the type that \$securityResults is being assigned
to (see https://psalm.dev/032)

WARNING: MixedArrayAccess -
src/Utils/FileUtils.php:45:13 - Cannot access array value on mixed variable \$data[\"key\"]
(see https://psalm.dev/063)";

        // Use reflection to access the private method
        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('parsePsalmOutput');
        $method->setAccessible(true);

        $result = $method->invoke($this->analysisService, $psalmOutput);

        $this->assertCount(2, $result);

        // Check first error
        $this->assertEquals('src/Command/AnalyzeCommand.php', $result[0]['file']);
        $this->assertEquals(216, $result[0]['line']);
        $this->assertEquals(21, $result[0]['column']);
        $this->assertEquals('error', $result[0]['severity']);
        $this->assertEquals('MixedAssignment', $result[0]['type']);
        $this->assertStringContainsString('Unable to determine the type', $result[0]['message']);
        $this->assertStringNotContainsString('psalm.dev', $result[0]['message']);

        // Check second warning
        $this->assertEquals('src/Utils/FileUtils.php', $result[1]['file']);
        $this->assertEquals(45, $result[1]['line']);
        $this->assertEquals(13, $result[1]['column']);
        $this->assertEquals('warning', $result[1]['severity']);
        $this->assertEquals('MixedArrayAccess', $result[1]['type']);
        $this->assertStringContainsString('Cannot access array value', $result[1]['message']);
    }

    public function testParsePsalmOutputWithEmptyOutput(): void
    {
        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('parsePsalmOutput');
        $method->setAccessible(true);

        $result = $method->invoke($this->analysisService, '');

        $this->assertEmpty($result);
    }

    public function testParsePsalmOutputWithNoIssues(): void
    {
        $psalmOutput = "Psalm completed successfully with no issues found.";

        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('parsePsalmOutput');
        $method->setAccessible(true);

        $result = $method->invoke($this->analysisService, $psalmOutput);

        $this->assertEmpty($result);
    }

    public function testRemoveProjectRoot(): void
    {
        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('removeProjectRoot');
        $method->setAccessible(true);

        // Test with full project root path
        $fullPath = $this->testProjectRoot . '/src/Command/AnalyzeCommand.php';
        $result = $method->invoke($this->analysisService, $fullPath);
        $this->assertEquals('src/Command/AnalyzeCommand.php', $result);

        // Test with relative path
        $relativePath = 'src/Command/AnalyzeCommand.php';
        $result = $method->invoke($this->analysisService, $relativePath);
        $this->assertEquals('src/Command/AnalyzeCommand.php', $result);

        // Test with absolute path not containing project root
        $otherPath = '/other/path/file.php';
        $result = $method->invoke($this->analysisService, $otherPath);
        $this->assertEquals('other/path/file.php', $result);
    }

    public function testParsePsalmOutputWithMalformedError(): void
    {
        $psalmOutput = "ERROR: SomeError -
This is a malformed error without proper file path and line info";

        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('parsePsalmOutput');
        $method->setAccessible(true);

        $result = $method->invoke($this->analysisService, $psalmOutput);

        // Should handle gracefully and return empty result for malformed errors
        $this->assertEmpty($result);
    }

    public function testParsePsalmOutputWithFilePathPattern(): void
    {
        $psalmOutput = "ERROR: SomeError -
Something about src/Utils/Helper.php:123 and some other text";

        $reflection = new \ReflectionClass($this->analysisService);
        $method = $reflection->getMethod('parsePsalmOutput');
        $method->setAccessible(true);

        $result = $method->invoke($this->analysisService, $psalmOutput);

        $this->assertCount(1, $result);
        $this->assertEquals('src/Utils/Helper.php', $result[0]['file']);
        $this->assertEquals(123, $result[0]['line']);
        $this->assertEquals('error', $result[0]['severity']);
        $this->assertEquals('SomeError', $result[0]['type']);
    }
}
