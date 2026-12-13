<?php

declare(strict_types=1);

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\InputOptionsTrait;

class InputOptionsTraitTest extends TestCase
{
    /**
     * @dataProvider invalidTimeoutProvider
     */
    public function testInvalidTimeoutIsRejected(mixed $value): void
    {
        $this->expectException(\RuntimeException::class);
        $this->harness()->parseTimeoutForTest($value);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidTimeoutProvider(): array
    {
        return [
            'nonnumeric' => ['abc'],
            'negative' => ['-1'],
            'zero' => [0],
            'fractional' => ['1.5'],
            'overflow' => ['999999999999999999999999999'],
            'too large' => ['3601'],
            'null' => [null],
        ];
    }

    public function testBoundaryAndOrdinaryValidTimeoutsAreAccepted(): void
    {
        $harness = $this->harness();
        $this->assertSame(1, $harness->parseTimeoutForTest('1'));
        $this->assertSame(300, $harness->parseTimeoutForTest(300));
        $this->assertSame(3600, $harness->parseTimeoutForTest('3600'));
        $this->assertSame('1-3600 seconds', $harness->timeoutRangeDescriptionForTest());
    }

    private function harness(): object
    {
        return new class {
            use InputOptionsTrait {
                parseTimeout as public parseTimeoutForTest;
                timeoutRangeDescription as public timeoutRangeDescriptionForTest;
            }
        };
    }
}
