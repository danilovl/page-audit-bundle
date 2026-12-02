<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\Chart\{
    PageAuditAxisTick,
    PageAuditCharts,
    PageAuditHistogramBar,
    PageAuditScatterPoint,
    PageAuditSectionBar
};
use Danilovl\PageAuditBundle\DTO\PageAuditPage;
use Danilovl\PageAuditBundle\Enum\PageAuditGrade;
use Danilovl\PageAuditBundle\Factory\{
    PageAuditChartFactory,
    PageAuditSummaryFactory
};
use Danilovl\PageAuditBundle\Service\PageAuditRouteNameResolver;
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditPageTrait,
    PageAuditSettingsTrait
};
use PHPUnit\Framework\TestCase;

class PageAuditChartFactoryTest extends TestCase
{
    use PageAuditPageTrait;
    use PageAuditSettingsTrait;

    private PageAuditChartFactory $factory;

    private PageAuditSummaryFactory $summaryFactory;

    protected function setUp(): void
    {
        $settings = $this->createSettings();
        $resolver = new PageAuditRouteNameResolver($settings);
        $this->factory = new PageAuditChartFactory($settings, $resolver);
        $this->summaryFactory = new PageAuditSummaryFactory;
    }

    public function testEmptyPagesUseThresholdAxes(): void
    {
        $charts = $this->createCharts([]);

        $scatter = $charts->scatter;
        $xLabels = array_map(static fn (PageAuditAxisTick $tick): string => $tick->label, $scatter->xTicks);
        $yLabels = array_map(static fn (PageAuditAxisTick $tick): string => $tick->label, $scatter->yTicks);

        $this->assertSame([], $charts->sections);
        $this->assertSame(0, $charts->hiddenSectionCount);
        $this->assertSame([], $scatter->points);
        $this->assertSame(['10 ms', '30 ms', '100 ms', '300 ms', '1 s', '3 s'], $xLabels);
        $this->assertSame(['1', '3', '10', '30', '100'], $yLabels);
        $this->assertSame(3_000.0, $scatter->timeMax);
        $this->assertSame(100.0, $scatter->queryMax);
        $this->assertSame(10.0, $scatter->timeMin);
        $this->assertSame(1.0, $scatter->queryMin);
    }

    public function testThresholdLinePositions(): void
    {
        $charts = $this->createCharts([]);

        $scatter = $charts->scatter;
        $this->assertSame(68.59, $scatter->timeWarningX);
        $this->assertSame(87.85, $scatter->timeCriticalX);
        $this->assertSame(26.14, $scatter->queryWarningY);
        $this->assertSame(0.0, $scatter->queryCriticalY);
        $this->assertSame(0.0, $scatter->xTicks[0]->position);
        $this->assertSame(100.0, $scatter->xTicks[5]->position);
        $this->assertSame(100.0, $scatter->yTicks[0]->position);
        $this->assertSame(0.0, $scatter->yTicks[4]->position);
    }

    public function testAxesGrowWithSlowPages(): void
    {
        $pages = [
            $this->createPage(totalMs: 50_000.0, queryCount: 500)
        ];

        $charts = $this->createCharts($pages);

        $scatter = $charts->scatter;
        $xTicks = $scatter->xTicks;
        $lastXTick = end($xTicks);
        $this->assertInstanceOf(PageAuditAxisTick::class, $lastXTick);
        $this->assertSame(100_000.0, $scatter->timeMax);
        $this->assertSame(1_000.0, $scatter->queryMax);
        $this->assertSame('100 s', $lastXTick->label);
    }

    public function testPointsSortedByGradeWeight(): void
    {
        $pages = [
            $this->createPage(index: 0, grade: PageAuditGrade::CRITICAL, totalMs: 5.0),
            $this->createPage(index: 1, grade: PageAuditGrade::GOOD, totalMs: 3_000.0, queryCount: 100),
            $this->createPage(index: 2, grade: PageAuditGrade::WARNING)
        ];

        $charts = $this->createCharts($pages);

        $points = $charts->scatter->points;
        $indexes = array_map(static fn (PageAuditScatterPoint $point): int => $point->page->index, $points);
        $this->assertSame([1, 2, 0], $indexes);
        $this->assertSame(100.0, $points[0]->x);
        $this->assertSame(0.0, $points[0]->y);
        $this->assertSame(0.0, $points[2]->x);
        $this->assertSame(100.0, $points[2]->y);
    }

    public function testSectionsOrderedByProblems(): void
    {
        $pages = [
            $this->createPage(route: 'product_list'),
            $this->createPage(route: 'product_show'),
            $this->createPage(route: 'product_edit'),
            $this->createPage(route: 'order_list', grade: PageAuditGrade::WARNING),
            $this->createPage(route: 'api_user_show', grade: PageAuditGrade::CRITICAL)
        ];

        $charts = $this->createCharts($pages);

        $sections = array_map(static fn (PageAuditSectionBar $bar): string => $bar->section, $charts->sections);
        $this->assertSame(['user', 'order', 'product'], $sections);
        $productBar = $charts->sections[2];
        $userBar = $charts->sections[0];
        $this->assertSame(100.0, $productBar->widthPercent);
        $this->assertSame(100.0, $productBar->goodPercent);
        $this->assertSame(33.33, $userBar->widthPercent);
        $this->assertSame(100.0, $userBar->criticalPercent);
    }

    public function testSectionsAreLimited(): void
    {
        $pages = [];
        for ($index = 0; $index < 12; $index++) {
            $route = 'section' . $index . '_list';
            $pages[] = $this->createPage(index: $index, route: $route);
        }

        $charts = $this->createCharts($pages);

        $this->assertCount(10, $charts->sections);
        $this->assertSame(2, $charts->hiddenSectionCount);
    }

    public function testHistogramBars(): void
    {
        $pages = [
            $this->createPage(index: 0, totalMs: 10.0),
            $this->createPage(index: 1, totalMs: 120.0, grade: PageAuditGrade::WARNING),
            $this->createPage(index: 2, totalMs: 150.0),
            $this->createPage(index: 3, totalMs: 9_000.0, grade: PageAuditGrade::CRITICAL)
        ];

        $charts = $this->createCharts($pages);

        $histogram = $charts->histogram;
        $labels = array_map(static fn (PageAuditHistogramBar $bar): string => $bar->label, $histogram);
        $counts = array_map(static fn (PageAuditHistogramBar $bar): int => $bar->count, $histogram);
        $expectedLabels = [
            '< 50 ms',
            '50 ms – 100 ms',
            '100 ms – 200 ms',
            '200 ms – 500 ms',
            '500 ms – 1 s',
            '1 s – 2 s',
            '2 s – 5 s',
            '≥ 5 s'
        ];
        $this->assertSame($expectedLabels, $labels);
        $this->assertSame([1, 0, 2, 0, 0, 0, 0, 1], $counts);
        $this->assertSame(50.0, $histogram[2]->warningPercent);
        $this->assertSame(50.0, $histogram[2]->goodPercent);
        $this->assertSame(50.0, $histogram[7]->criticalPercent);
        $this->assertTrue($histogram[2]->hasMedian);
        $this->assertTrue($histogram[7]->hasP95);
        $this->assertFalse($histogram[0]->hasMedian);
    }

    public function testEmptyHistogramHasNoMarkers(): void
    {
        $charts = $this->createCharts([]);

        foreach ($charts->histogram as $bar) {
            $this->assertSame(0, $bar->count);
            $this->assertFalse($bar->hasMedian);
            $this->assertFalse($bar->hasP95);
        }
    }

    /**
     * @param list<PageAuditPage> $pages
     */
    private function createCharts(array $pages): PageAuditCharts
    {
        $summary = $this->summaryFactory->create($pages);

        return $this->factory->create($pages, $summary);
    }
}
