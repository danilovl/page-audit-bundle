<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\Helper\PageAuditFormatHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditFormatHelperTest extends TestCase
{
    #[DataProvider('provideMillisecondsFormatCases')]
    public function testMillisecondsFormat(int|float $value, string $expected): void
    {
        $formatted = PageAuditFormatHelper::milliseconds($value);

        $this->assertSame($expected, $formatted);
    }

    #[DataProvider('provideBytesFormatCases')]
    public function testBytesFormat(int|float $value, string $expected): void
    {
        $formatted = PageAuditFormatHelper::bytes($value);

        $this->assertSame($expected, $formatted);
    }

    #[DataProvider('provideNumberFormatCases')]
    public function testNumberFormat(int|float $value, string $expected): void
    {
        $formatted = PageAuditFormatHelper::number($value);

        $this->assertSame($expected, $formatted);
    }

    #[DataProvider('provideTimesFormatCases')]
    public function testTimesFormat(int|float $value, string $expected): void
    {
        $formatted = PageAuditFormatHelper::times($value);

        $this->assertSame($expected, $formatted);
    }

    public static function provideMillisecondsFormatCases(): Generator
    {
        yield 'zero' => [0, '0.0 ms'];
        yield 'below ten' => [9.94, '9.9 ms'];
        yield 'ten' => [10, '10 ms'];
        yield 'rounded' => [123.6, '124 ms'];
        yield 'thousands' => [12_345.4, '12 345 ms'];
    }

    public static function provideBytesFormatCases(): Generator
    {
        yield 'zero' => [0, '0 B'];
        yield 'bytes' => [1_023, '1 023 B'];
        yield 'kilobyte' => [1_024, '1.0 KB'];
        yield 'kilobytes' => [1_536, '1.5 KB'];
        yield 'megabytes' => [5_242_880, '5.0 MB'];
        yield 'gigabytes' => [3_221_225_472, '3.0 GB'];
        yield 'above gigabytes' => [5_497_558_138_880, '5 120.0 GB'];
        yield 'float' => [512.7, '513 B'];
    }

    public static function provideNumberFormatCases(): Generator
    {
        yield 'zero' => [0, '0'];
        yield 'small' => [999, '999'];
        yield 'thousands' => [1_234_567, '1 234 567'];
        yield 'float' => [1_234.5, '1 235'];
    }

    public static function provideTimesFormatCases(): Generator
    {
        yield 'one' => [1, '1×'];
        yield 'thousands' => [1_500, '1 500×'];
        yield 'float' => [2.4, '2×'];
    }
}
