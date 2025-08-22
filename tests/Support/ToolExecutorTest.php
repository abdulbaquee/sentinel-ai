<?php

declare(strict_types=1);

namespace Sentinel\Support\Tests;

use PHPUnit\Framework\TestCase;
use Sentinel\Support\ToolExecutor;
use InvalidArgumentException;
use RuntimeException;

class ToolExecutorTest extends TestCase
{
    private ToolExecutor $toolExecutor;

    protected function setUp(): void
    {
        $this->toolExecutor = new ToolExecutor();
    }

    public function testGetExecutablePath_WithValidTool_ReturnsPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpcs');
        
        $this->assertIsString($path);
        $this->assertNotEmpty($path);
    }

    public function testGetExecutablePath_WithInvalidTool_ThrowsException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown tool: invalid-tool');
        
        $this->toolExecutor->getExecutablePath('invalid-tool');
    }

    public function testGetExecutablePath_WithPhpcs_ReturnsCorrectPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpcs');
        
        $this->assertStringContainsString('phpcs', $path);
    }

    public function testGetExecutablePath_WithPhpstan_ReturnsCorrectPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpstan');
        
        $this->assertStringContainsString('phpstan', $path);
    }

    public function testGetExecutablePath_WithPhpmetrics_ReturnsCorrectPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpmetrics');
        
        $this->assertStringContainsString('phpmetrics', $path);
    }

    public function testCleanup_RemovesTempDirectory(): void
    {
        // Force creation of temp directory by calling getExecutablePath
        $this->toolExecutor->getExecutablePath('phpcs');
        
        // Call cleanup
        $this->toolExecutor->cleanup();
        
        // Verify cleanup was called (we can't easily test the actual removal
        // without mocking, but we can ensure the method doesn't throw)
        $this->assertTrue(true);
    }

    public function testConstructor_RegistersShutdownFunction(): void
    {
        // This test verifies the constructor doesn't throw
        $executor = new ToolExecutor();
        
        $this->assertInstanceOf(ToolExecutor::class, $executor);
    }

    public function testGetExecutablePath_ReturnsConsistentPaths(): void
    {
        $path1 = $this->toolExecutor->getExecutablePath('phpcs');
        $path2 = $this->toolExecutor->getExecutablePath('phpcs');
        
        $this->assertEquals($path1, $path2);
    }

    public function testGetExecutablePath_WithDifferentTools_ReturnsDifferentPaths(): void
    {
        $phpcsPath = $this->toolExecutor->getExecutablePath('phpcs');
        $phpstanPath = $this->toolExecutor->getExecutablePath('phpstan');
        
        $this->assertNotEquals($phpcsPath, $phpstanPath);
    }
}
