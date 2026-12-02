<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO\Chart;

use Danilovl\PageAuditBundle\DTO\Chart\PageAuditHistogramBar;
use Danilovl\PageAuditBundle\Enum\PageAuditGrade;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditHistogramBarTest extends TestCase
{
    #[DataProvider('provideContainsCases')]
    public function testContains(
        int $fromMs,
        ?int $toMs,
        float $milliseconds,
        bool $expected
    ): void {
        $bar = new PageAuditHistogramBar(label: 'bar', fromMs: $fromMs, toMs: $toMs);

        $this->assertSame($expected, $bar->contains($milliseconds));
    }

    public function testAddCountsGrades(): void
    {
        $bar = new PageAuditHistogramBar(label: '0-100', fromMs: 0, toMs: 100);
        $bar->add(PageAuditGrade::GOOD);
        $bar->add(PageAuditGrade::WARNING);
        $bar->add(PageAuditGrade::WARNING);
        $bar->add(PageAuditGrade::CRITICAL);

        $this->assertSame(4, $bar->count);
        $this->assertSame(1, $bar->goodCount);
        $this->assertSame(2, $bar->warningCount);
        $this->assertSame(1, $bar->criticalCount);
    }

    public function testCalculateUsesMaxCount(): void
    {
        $bar = new PageAuditHistogramBar(label: '0-100', fromMs: 0, toMs: 100);
        $bar->add(PageAuditGrade::GOOD);
        $bar->add(PageAuditGrade::WARNING);
        $bar->add(PageAuditGrade::CRITICAL);
        $bar->add(PageAuditGrade::CRITICAL);
        $bar->calculate(8);

        $this->assertSame(12.5, $bar->goodPercent);
        $this->assertSame(12.5, $bar->warningPercent);
        $this->assertSame(25.0, $bar->criticalPercent);
    }

    public function testCalculateWithZeroMax(): void
    {
        $bar = new PageAuditHistogramBar(label: '0-100', fromMs: 0, toMs: 100);
        $bar->calculate(0);

        $this->assertSame(0.0, $bar->goodPercent);
        $this->assertSame(0.0, $bar->criticalPercent);
    }

    public static function provideContainsCases(): Generator
    {
        yield 'lower bound inclusive' => [100, 200, 100.0, true];
        yield 'inside' => [100, 200, 150.5, true];
        yield 'upper bound exclusive' => [100, 200, 200.0, false];
        yield 'below' => [100, 200, 99.9, false];
        yield 'open end' => [1_000, null, 99_999.0, true];
        yield 'open end below' => [1_000, null, 999.0, false];
    }
}
