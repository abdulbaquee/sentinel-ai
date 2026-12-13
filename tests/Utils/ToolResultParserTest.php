<?php

declare(strict_types=1);

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\AnalysisStatus;
use Sentinel\Utils\ToolResultParser;
use Symfony\Component\Process\Process;

class ToolResultParserTest extends TestCase
{
    private ToolResultParser $parser;
    private string $projectRoot;

    protected function setUp(): void
    {
        $this->parser = new ToolResultParser(dirname(__DIR__, 2));
        $this->projectRoot = dirname(__DIR__, 2);
    }

    public function testRealPhpcsFindingsMatchKnownFixture(): void
    {
        $process = $this->runPhpcs($this->projectRoot . '/tests/fixtures/fixable_autofix.php');
        $result = $this->parser->parsePhpcs($process);

        $this->assertSame(AnalysisStatus::SUCCESS, $result['status']);
        $this->assertSame(8, $result['errors']);
        $this->assertSame(0, $result['warnings']);
        $this->assertCount(8, $result['issues']);

        foreach ($result['issues'] as $issue) {
            $this->assertSame('ERROR', $issue['type']);
            $this->assertTrue($issue['fixable']);
            $this->assertSame('tests/fixtures/fixable_autofix.php', $issue['file']);
        }
    }

    public function testRealPhpcsCleanFixtureIsSuccessfulWithoutFindings(): void
    {
        $process = $this->runPhpcs($this->projectRoot . '/tests/fixtures/clean_psr12.php');
        $result = $this->parser->parsePhpcs($process);

        $this->assertSame(AnalysisStatus::SUCCESS, $result['status']);
        $this->assertSame(0, $result['errors']);
        $this->assertSame(0, $result['warnings']);
        $this->assertSame([], $result['issues']);
    }

    public function testPhpcsToolFailureIsNotACleanResult(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'fwrite(STDERR, "tool exploded"); exit(3);']);
        $process->run();

        $result = $this->parser->parsePhpcs($process);

        $this->assertSame(AnalysisStatus::FAILURE, $result['status']);
        $this->assertSame(0, $result['errors']);
        $this->assertStringContainsString('exit code 3', (string) $result['error']);
        $this->assertStringContainsString('tool exploded', (string) $result['error']);
    }

    public function testPhpcsMissingJsonIsNotACleanResult(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'echo "No report here"; exit(0);']);
        $process->run();

        $result = $this->parser->parsePhpcs($process);

        $this->assertSame(AnalysisStatus::FAILURE, $result['status']);
        $this->assertStringContainsString('no json report', strtolower((string) $result['error']));
    }

    public function testPhpcsIncompleteJsonIsNotACleanResult(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'echo "{\"totals\":{\"errors\":1,\"warnings\":0}}"; exit(1);']);
        $process->run();

        $result = $this->parser->parsePhpcs($process);

        $this->assertSame(AnalysisStatus::FAILURE, $result['status']);
        $this->assertStringContainsString('incomplete', strtolower((string) $result['error']));
    }

    public function testPhpcsJsonWithBracesInMessagesIsParsed(): void
    {
        $process = new Process([
            PHP_BINARY,
            '-r',
            'echo "warning before json\n";'
            . 'echo json_encode(["totals" => ["errors" => 1, "warnings" => 0, "fixable" => 0], "files" => ['
            . '"/tmp/example.php" => ["errors" => 1, "warnings" => 0, "messages" => [['
            . '"type" => "ERROR", "line" => 2, "column" => 1, "message" => "Unexpected { brace } in string",'
            . ' "source" => "Example.Rule", "fixable" => false, "severity" => 5'
            . ']]]]]);'
            . 'exit(1);',
        ]);
        $process->run();

        $result = $this->parser->parsePhpcs($process);

        $this->assertSame(AnalysisStatus::SUCCESS, $result['status']);
        $this->assertSame(1, $result['errors']);
        $this->assertSame('Unexpected { brace } in string', $result['issues'][0]['message']);
    }

    public function testPhpcsRejectsInvalidFindingDespiteMatchingTotalCount(): void
    {
        $data = [
            'totals' => ['errors' => 1, 'warnings' => 0, 'fixable' => 0],
            'files' => ['Example.php' => [
                'errors' => 1, 'warnings' => 0,
                'messages' => [['type' => 'UNKNOWN', 'line' => 2, 'message' => 'fixture']],
            ]],
        ];
        $process = new Process([PHP_BINARY, '-r', 'echo $argv[1]; exit(1);', json_encode($data)]);
        $process->run();
        self::assertSame(AnalysisStatus::FAILURE, $this->parser->parsePhpcs($process)['status']);
    }

    public function testPhpStanRejectsIncompleteOrInconsistentEnvelope(): void
    {
        foreach ([
            '{"files":[]}',
            '{"totals":{"errors":0,"file_errors":1},"files":[],"errors":[]}',
            '{"totals":{"errors":1,"file_errors":0},"files":[],"errors":[null]}',
        ] as $json) {
            $process = new Process([PHP_BINARY, '-r', 'echo $argv[1];', $json]);
            $process->run();
            self::assertSame(AnalysisStatus::FAILURE, $this->parser->parsePhpStan($process)['status']);
        }
    }

    public function testRealPhpStanFindingsMatchKnownFixture(): void
    {
        $process = $this->runPhpStan($this->projectRoot . '/tests/fixtures/test_violations.php');
        $result = $this->parser->parsePhpStan($process);

        $this->assertSame(AnalysisStatus::SUCCESS, $result['status']);
        $this->assertSame(3, $result['issues']);
        $this->assertCount(3, $result['issueDetails']);
        $this->assertStringContainsString(
            'has no return type specified',
            $result['issueDetails'][0]['message']
        );
    }

    public function testPhpStanToolFailureIsNotACleanResult(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'fwrite(STDERR, "phpstan failed"); exit(4);']);
        $process->run();

        $result = $this->parser->parsePhpStan($process);

        $this->assertSame(AnalysisStatus::FAILURE, $result['status']);
        $this->assertSame(0, $result['issues']);
        $this->assertStringContainsString('exit code 4', (string) $result['error']);
    }

    public function testPhpMetricsFailureIsNotVerifiedZeroMetrics(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'fwrite(STDERR, "metrics failed"); exit(2);']);
        $process->run();

        $result = $this->parser->parsePhpMetrics($process);

        $this->assertSame(AnalysisStatus::FAILURE, $result['status']);
        $this->assertSame(0.0, $result['complexity']);
        $this->assertSame(0, $result['functions']);
        $this->assertStringContainsString('exit code 2', (string) $result['error']);
    }

    public function testPhpMetricsMissingMetricsIsNotACleanResult(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'echo "no metrics"; exit(0);']);
        $process->run();

        $result = $this->parser->parsePhpMetrics($process);

        $this->assertSame(AnalysisStatus::FAILURE, $result['status']);
        $this->assertStringContainsString('expected metrics', (string) $result['error']);
    }

    public function testPhpMetricsRejectsNonNumericAndDuplicateMetrics(): void
    {
        foreach ([
            "Methods 3\nAverage Cyclomatic complexity by class invalid\n",
            "Methods 3\nMethods 4\nAverage Cyclomatic complexity by class 1.5\n",
        ] as $data) {
            $process = new Process([PHP_BINARY, '-r', 'echo $argv[1];', $data]);
            $process->run();
            self::assertSame(AnalysisStatus::FAILURE, $this->parser->parsePhpMetrics($process)['status']);
        }
    }

    private function runPhpcs(string $path): Process
    {
        $process = new Process([
            PHP_BINARY,
            '-d',
            'error_reporting=24575',
            $this->projectRoot . '/vendor/bin/phpcs',
            '--standard=PSR12',
            '--report=json',
            '--no-colors',
            '--no-cache',
            $path,
        ], $this->projectRoot);
        $process->setTimeout(60);
        $process->run();

        return $process;
    }

    private function runPhpStan(string $path): Process
    {
        $process = new Process([
            PHP_BINARY,
            '-d',
            'error_reporting=24575',
            $this->projectRoot . '/vendor/phpstan/phpstan/phpstan',
            'analyse',
            '--configuration=' . $this->projectRoot . '/config/phpstan.neon',
            '--error-format=json',
            '--no-progress',
            '--no-interaction',
            '--memory-limit=1G',
            $path,
        ], $this->projectRoot);
        $process->setTimeout(120);
        $process->run();

        return $process;
    }
}
