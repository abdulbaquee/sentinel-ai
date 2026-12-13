<?php

declare(strict_types=1);

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\HtmlReportGenerator;
use Sentinel\Utils\SafeReportWriter;

class SafeReportWriterTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/sentinel-report-test-' . uniqid('', true);
        mkdir($this->tempDir, 0700, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testHtmlSymlinkDestinationIsRejectedWithoutChangingExternalBytes(): void
    {
        $external = $this->tempDir . '/external.html';
        file_put_contents($external, 'external bytes');
        symlink($external, $this->tempDir . '/report.html');

        try {
            SafeReportWriter::write($this->tempDir . '/report.html', 'replacement', $this->tempDir);
            $this->fail('A symlinked HTML destination must be rejected.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('symbolic link', $error->getMessage());
        }

        $this->assertSame('external bytes', file_get_contents($external));
    }

    public function testStylesheetSymlinkDestinationIsRejectedWithoutChangingExternalBytes(): void
    {
        $external = $this->tempDir . '/external.css';
        file_put_contents($external, 'body { color: red; }');
        symlink($external, $this->tempDir . '/report.css');

        $generator = new HtmlReportGenerator('fixture', $this->tempDir);
        try {
            $generator->copyCssFile($this->tempDir . '/report.html', $this->tempDir);
            $this->fail('A symlinked stylesheet destination must be rejected.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('symbolic link', $error->getMessage());
        }

        $this->assertSame('body { color: red; }', file_get_contents($external));
    }

    public function testLinkedReportDirectoryIsRejected(): void
    {
        $outside = $this->tempDir . '/outside';
        mkdir($outside, 0700, true);
        $linked = $this->tempDir . '/reports';
        symlink($outside, $linked);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('symbolic link');
        try {
            SafeReportWriter::write($linked . '/report.html', 'html', $this->tempDir);
        } finally {
            $this->assertSame([], array_values(array_diff(scandir($outside) ?: [], ['.', '..'])));
        }
    }

    public function testLinkedIntermediateDirectoryIsRejected(): void
    {
        $real = $this->tempDir . '/real';
        mkdir($real . '/sub', 0700, true);
        symlink($real, $this->tempDir . '/linked');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('symbolic link');
        try {
            SafeReportWriter::write($this->tempDir . '/linked/sub/report.html', 'html', $this->tempDir);
        } finally {
            $this->assertFileDoesNotExist($real . '/sub/report.html');
        }
    }

    public function testHardLinkedDestinationIsRejectedWithoutChangingEitherPath(): void
    {
        $target = $this->tempDir . '/report.html';
        $external = $this->tempDir . '/external.html';
        file_put_contents($external, 'external bytes');
        link($external, $target);

        try {
            SafeReportWriter::write($target, 'replacement', $this->tempDir);
            $this->fail('A hard-linked report destination must be rejected.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('hard-linked', $error->getMessage());
        }

        $this->assertSame('external bytes', file_get_contents($target));
        $this->assertSame('external bytes', file_get_contents($external));
    }

    public function testExplicitDestinationIsWrittenAtomically(): void
    {
        $destination = $this->tempDir . '/explicit/report.html';
        SafeReportWriter::write($destination, '<html>report</html>', null);

        $this->assertSame('<html>report</html>', file_get_contents($destination));
        $this->assertSame([], glob($this->tempDir . '/explicit/.sentinel-report-*.tmp') ?: []);
    }

    public function testBoundaryEscapeIsRejected(): void
    {
        $boundary = $this->tempDir . '/boundary';
        $outside = $this->tempDir . '/outside';
        mkdir($boundary, 0700, true);
        mkdir($outside, 0700, true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('escapes its output boundary');
        SafeReportWriter::write($outside . '/report.html', 'html', $boundary);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_link($path) || is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirectory($path);
            }
        }
        rmdir($directory);
    }
}
