<?php

declare(strict_types=1);

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\CustomRuleManager;

class CustomRuleManagerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/sentinel-rule-test-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testRegexRuleSmokeTest(): void
    {
        $manager = new CustomRuleManager($this->tempDir);
        $manager->saveRule('no-eval', [
            'type' => 'regex',
            'pattern' => '/\beval\s*\(/',
            'severity' => 'error',
            'message' => 'eval() is forbidden',
        ]);

        $source = "<?php\n\neval('1 + 1');\n";
        $issues = $manager->applyCustomRules($source, 'example.php');

        $this->assertCount(1, $issues);
        $this->assertSame('no-eval', $issues[0]['rule']);
        $this->assertSame('error', $issues[0]['severity']);
        $this->assertSame(3, $issues[0]['line']);
        $this->assertSame('eval() is forbidden', $issues[0]['message']);
    }

    public function testMalformedRulesFailExplicitly(): void
    {
        $manager = new CustomRuleManager($this->tempDir);
        mkdir($this->tempDir . '/.sentinel');
        file_put_contents($this->tempDir . '/.sentinel/custom-rules.json', '{broken');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid custom rules JSON');
        $manager->applyCustomRules('<?php', 'fixture.php');
    }

    public function testInvalidRulesAreRejectedBeforeSaving(): void
    {
        $manager = new CustomRuleManager($this->tempDir);
        $rule = ['pattern' => '/[/', 'message' => 'Example', 'severity' => 'warning'];
        self::assertFalse($manager->saveRule('bad-regex', $rule + ['type' => 'regex']));
        self::assertFalse($manager->saveRule('bad-type', $rule + ['type' => 'unknown']));
        self::assertSame([], $manager->getAllRules());
    }

    public function testTooManyMatchesFailsTheAnalysis(): void
    {
        $manager = new CustomRuleManager($this->tempDir);
        self::assertTrue($manager->saveRule('limit', [
            'type' => 'regex', 'pattern' => '/x/', 'severity' => 'warning', 'message' => 'fixture',
        ]));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('match limit exceeded');
        $manager->applyCustomRules(str_repeat('x', 1001), 'fixture.php');
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
