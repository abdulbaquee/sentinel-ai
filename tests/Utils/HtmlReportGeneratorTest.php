<?php

declare(strict_types=1);

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\HtmlReportGenerator;

class HtmlReportGeneratorTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/sentinel-html-test-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $files = array_diff(scandir($this->tempDir) ?: [], ['.', '..']);
            foreach ($files as $file) {
                unlink($this->tempDir . '/' . $file);
            }
            rmdir($this->tempDir);
        }
    }

    public function testUntrustedTextStaysInTextNodesAndFailureCannotLookClean(): void
    {
        $text = '<script id="inert">sample</script><img id="inert-img" src="sample">';
        $generator = new HtmlReportGenerator($text, $text);
        $generator->setPhpcsResults(['status' => 'failure', 'error' => $text]);
        $generator->setPhpStanResults([
            'status' => 'success',
            'issues' => 1,
            'issueDetails' => [['file' => $text, 'line' => 2, 'severity' => $text, 'message' => $text]],
        ]);
        $generator->setPhpMetricsResults(['status' => 'unavailable']);
        $generator->setPhpcpdResults([
            'status' => 'success',
            'duplicates' => [['file1' => $text, 'file2' => $text, 'lines' => 2]],
        ]);

        $dom = new \DOMDocument();
        self::assertTrue($dom->loadHTML('<?xml encoding="UTF-8">' . $generator->generateHtml(), LIBXML_NOERROR));
        $xpath = new \DOMXPath($dom);
        self::assertSame(0.0, $xpath->evaluate('count(//script | //img | //*[@onclick or @onkeyup])'));
        self::assertStringContainsString($text, $dom->textContent);
        self::assertStringContainsString('Failed', $dom->textContent);
        self::assertStringContainsString('Unavailable', $dom->textContent);
        self::assertStringNotContainsString('No Issues', $dom->textContent);
    }

    public function testHtmlReportSmokeTest(): void
    {
        $generator = new HtmlReportGenerator('fixture-project', $this->tempDir);
        $generator->setPhpcsResults([
            'status' => 'success',
            'errors' => 1,
            'warnings' => 0,
            'issues' => [
                [
                    'type' => 'ERROR',
                    'file' => 'src/Example.php',
                    'line' => 7,
                    'message' => 'Example finding',
                    'source' => 'PSR12.Example.Rule',
                    'fixable' => true,
                    'severity' => 5,
                ],
            ],
        ]);
        $generator->setPhpStanResults([
            'status' => 'success',
            'issues' => 1,
            'issueDetails' => [
                [
                    'file' => 'src/Example.php',
                    'line' => 9,
                    'column' => 0,
                    'message' => 'PHPStan finding',
                    'severity' => 'error',
                    'type' => 'Static Analysis',
                ],
            ],
        ]);
        $generator->setPhpMetricsResults(['status' => 'success', 'complexity' => 2.5, 'functions' => 3]);
        $generator->setPhpcpdResults(['status' => 'success', 'duplicates' => []]);

        $html = $generator->generateHtml();
        $this->assertStringContainsString('WebGrapple Sentinel', $html);
        $this->assertStringContainsString('Example finding', $html);
        $this->assertStringContainsString('PHPStan finding', $html);

        $reportPath = $this->tempDir . '/report.html';
        file_put_contents($reportPath, $html);
        $generator->copyCssFile($reportPath);

        $this->assertFileExists($reportPath);
        $this->assertFileExists($this->tempDir . '/report.css');
        $this->assertGreaterThan(1000, (int) filesize($reportPath));
    }
}
