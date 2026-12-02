<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditServerMetrics,
    PageAuditTimingRow,
    PageAuditTimingSegment
};
use Danilovl\PageAuditBundle\Factory\PageAuditTimingFactory;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditPageTrait;
use PHPUnit\Framework\TestCase;

class PageAuditTimingFactoryTest extends TestCase
{
    use PageAuditPageTrait;

    private PageAuditTimingFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new PageAuditTimingFactory;
    }

    public function testNoMetricsGivesNoSegments(): void
    {
        $page = $this->createPage(totalMs: 100.0);

        $segments = $this->factory->create($page, null);

        $this->assertSame([], $segments);
    }

    public function testZeroTimeGivesNoSegments(): void
    {
        $page = $this->createPage(totalMs: 0.0);
        $metrics = $this->createMetrics(10.0, 5.0, 35.0);

        $segments = $this->factory->create($page, $metrics);

        $this->assertSame([], $segments);
    }

    public function testSegmentsSplitTotalTime(): void
    {
        $page = $this->createPage(totalMs: 100.0);
        $metrics = $this->createMetrics(10.0, 5.0, 35.0);

        $segments = $this->factory->create($page, $metrics);

        $labels = array_map(static fn (PageAuditTimingSegment $segment): string => $segment->labelKey, $segments);
        $tones = array_map(static fn (PageAuditTimingSegment $segment): string => $segment->tone, $segments);
        $milliseconds = array_map(static fn (PageAuditTimingSegment $segment): float => $segment->milliseconds, $segments);
        $percents = array_map(static fn (PageAuditTimingSegment $segment): float => $segment->percent, $segments);

        $expectedLabels = [
            'page_audit.timing_boot',
            'page_audit.timing_routing',
            'page_audit.timing_controller',
            'page_audit.timing_network'
        ];
        $this->assertSame($expectedLabels, $labels);
        $this->assertSame(['boot', 'routing', 'controller', 'network'], $tones);
        $this->assertSame([10.0, 5.0, 35.0, 50.0], $milliseconds);
        $this->assertSame([10.0, 5.0, 35.0, 50.0], $percents);
    }

    public function testServerLongerThanTotal(): void
    {
        $page = $this->createPage(totalMs: 40.0);
        $metrics = $this->createMetrics(10.0, 5.0, 35.0);

        $segments = $this->factory->create($page, $metrics);

        $percents = array_map(static fn (PageAuditTimingSegment $segment): float => $segment->percent, $segments);
        $this->assertSame([20.0, 10.0, 70.0, 0.0], $percents);
        $this->assertSame(0.0, $segments[3]->milliseconds);
    }

    public function testValuesAreRounded(): void
    {
        $page = $this->createPage(totalMs: 3.0);
        $metrics = $this->createMetrics(1.0, 1.0, 0.333_33);

        $segments = $this->factory->create($page, $metrics);

        $this->assertSame(0.33, $segments[2]->milliseconds);
        $this->assertSame(11.1, $segments[2]->percent);
        $this->assertSame(0.67, $segments[3]->milliseconds);
    }

    public function testNoMetricsGivesNoRows(): void
    {
        $page = $this->createPage(totalMs: 100.0);

        $rows = $this->factory->createRows($page, null);

        $this->assertSame([], $rows);
    }

    public function testRowsSplitFirstByteAndDownload(): void
    {
        $page = $this->createPage(totalMs: 100.0, ttfbMs: 60.0);
        $metrics = $this->createMetrics(10.0, 5.0, 35.0);

        $rows = $this->factory->createRows($page, $metrics);

        $labels = array_map(static fn (PageAuditTimingRow $row): string => $row->labelKey, $rows);
        $starts = array_map(static fn (PageAuditTimingRow $row): float => $row->startMs, $rows);
        $milliseconds = array_map(static fn (PageAuditTimingRow $row): float => $row->milliseconds, $rows);
        $offsets = array_map(static fn (PageAuditTimingRow $row): float => $row->offsetPercent, $rows);

        $expectedLabels = [
            'page_audit.timing_row.boot',
            'page_audit.timing_row.routing',
            'page_audit.timing_row.controller',
            'page_audit.timing_row.first_byte',
            'page_audit.timing_row.download'
        ];
        $this->assertSame($expectedLabels, $labels);
        $this->assertSame([0.0, 10.0, 15.0, 50.0, 60.0], $starts);
        $this->assertSame([10.0, 5.0, 35.0, 10.0, 40.0], $milliseconds);
        $this->assertSame([0.0, 10.0, 15.0, 50.0, 60.0], $offsets);
        $this->assertSame('page_audit.timing_row.download_help', $rows[4]->helpKey);
        $this->assertSame('download', $rows[4]->tone);
    }

    public function testRowsWithoutTtfbUseNetwork(): void
    {
        $page = $this->createPage(totalMs: 80.0, ttfbMs: 0.0);
        $metrics = $this->createMetrics(10.0, 5.0, 35.0);

        $rows = $this->factory->createRows($page, $metrics);

        $this->assertCount(4, $rows);
        $this->assertSame('page_audit.timing_row.network', $rows[3]->labelKey);
        $this->assertSame(30.0, $rows[3]->milliseconds);
        $this->assertSame(37.5, $rows[3]->percent);
    }

    public function testRowsServerLongerThanTtfb(): void
    {
        $page = $this->createPage(totalMs: 60.0, ttfbMs: 40.0);
        $metrics = $this->createMetrics(10.0, 5.0, 35.0);

        $rows = $this->factory->createRows($page, $metrics);

        $this->assertSame(0.0, $rows[3]->milliseconds);
        $this->assertSame(50.0, $rows[4]->startMs);
        $this->assertSame(10.0, $rows[4]->milliseconds);
    }

    private function createMetrics(
        float $bootMs,
        float $beforeControllerMs,
        float $controllerMs
    ): PageAuditServerMetrics {
        return new PageAuditServerMetrics(
            route: 'home',
            controller: null,
            totalMs: $bootMs + $beforeControllerMs + $controllerMs,
            bootMs: $bootMs,
            beforeControllerMs: $beforeControllerMs,
            controllerMs: $controllerMs,
            memoryPeakBytes: 0,
            queryCount: 0,
            queryTimeMs: 0.0,
            queries: []
        );
    }
}
