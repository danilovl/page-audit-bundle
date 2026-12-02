<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\Chart\{
    PageAuditAxisTick,
    PageAuditCharts,
    PageAuditHistogramBar,
    PageAuditScatterChart,
    PageAuditScatterPoint,
    PageAuditSectionBar
};
use Danilovl\PageAuditBundle\DTO\{
    PageAuditPage,
    PageAuditSettings,
    PageAuditSummary
};
use Danilovl\PageAuditBundle\Service\PageAuditRouteNameResolver;

readonly class PageAuditChartFactory
{
    private const int SECTION_LIMIT = 10;

    private const array TIME_TICKS = [10, 30, 100, 300, 1_000, 3_000, 10_000, 30_000, 100_000];

    private const array QUERY_TICKS = [1, 3, 10, 30, 100, 300, 1_000, 3_000, 10_000];

    private const array HISTOGRAM_EDGES = [0, 50, 100, 200, 500, 1_000, 2_000, 5_000];

    private const int MIN_TIME_MS = 10;

    private const int MIN_QUERIES = 1;

    private const int MILLISECONDS_IN_SECOND = 1_000;

    public function __construct(
        private PageAuditSettings $settings,
        private PageAuditRouteNameResolver $pageAuditRouteNameResolver
    ) {}

    /**
     * @param list<PageAuditPage> $pages
     */
    public function create(array $pages, PageAuditSummary $summary): PageAuditCharts
    {
        $sections = $this->createSections($pages);
        $visibleSections = array_slice($sections, 0, self::SECTION_LIMIT);
        $hiddenSectionCount = count($sections) - count($visibleSections);

        return new PageAuditCharts(
            sections: $visibleSections,
            hiddenSectionCount: $hiddenSectionCount,
            scatter: $this->createScatter($pages),
            histogram: $this->createHistogram($pages, $summary)
        );
    }

    /**
     * @param list<PageAuditPage> $pages
     * @return list<PageAuditSectionBar>
     */
    private function createSections(array $pages): array
    {
        $bars = [];
        foreach ($pages as $page) {
            $section = $this->pageAuditRouteNameResolver->section($page->route);
            $bar = $bars[$section] ?? new PageAuditSectionBar($section);
            $bar->add($page->grade);
            $bars[$section] = $bar;
        }

        $bars = array_values($bars);
        usort($bars, static fn (PageAuditSectionBar $left, PageAuditSectionBar $right): int => [$right->criticalCount, $right->warningCount, $right->getTotal()] <=> [$left->criticalCount, $left->warningCount, $left->getTotal()]);

        $totals = array_map(static fn (PageAuditSectionBar $bar): int => $bar->getTotal(), $bars);
        $maxTotal = $totals === [] ? 0 : max($totals);
        foreach ($bars as $bar) {
            $bar->calculate($maxTotal);
        }

        return $bars;
    }

    /**
     * @param list<PageAuditPage> $pages
     */
    private function createScatter(array $pages): PageAuditScatterChart
    {
        $thresholds = $this->settings->thresholds;
        $maxMs = (float) $thresholds->timeCriticalMs;
        $maxQueries = (float) $thresholds->queryCritical;
        foreach ($pages as $page) {
            $maxMs = max($maxMs, $page->totalMs);
            $maxQueries = max($maxQueries, (float) $page->queryCount);
        }

        $timeTicks = $this->ticks(self::TIME_TICKS, $maxMs);
        $queryTicks = $this->ticks(self::QUERY_TICKS, $maxQueries);
        $timeMax = (float) end($timeTicks);
        $queryMax = (float) end($queryTicks);

        $points = [];
        foreach ($pages as $page) {
            $x = $this->xPosition($page->totalMs, $timeMax);
            $y = $this->yPosition((float) $page->queryCount, $queryMax);
            $points[] = new PageAuditScatterPoint($page, $x, $y);
        }

        usort($points, static fn (PageAuditScatterPoint $left, PageAuditScatterPoint $right): int => $left->page->grade->weight() <=> $right->page->grade->weight());

        $xTicks = [];
        foreach ($timeTicks as $tick) {
            $position = $this->xPosition($tick, $timeMax);
            $label = $this->timeLabel($tick);
            $xTicks[] = new PageAuditAxisTick($position, $label);
        }

        $yTicks = [];
        foreach ($queryTicks as $tick) {
            $position = $this->yPosition($tick, $queryMax);
            $label = (string) $tick;
            $yTicks[] = new PageAuditAxisTick($position, $label);
        }

        return new PageAuditScatterChart(
            points: $points,
            xTicks: $xTicks,
            yTicks: $yTicks,
            timeWarningX: $this->xPosition($thresholds->timeWarningMs, $timeMax),
            timeCriticalX: $this->xPosition($thresholds->timeCriticalMs, $timeMax),
            queryWarningY: $this->yPosition($thresholds->queryWarning, $queryMax),
            queryCriticalY: $this->yPosition($thresholds->queryCritical, $queryMax),
            timeMin: self::MIN_TIME_MS,
            timeMax: $timeMax,
            queryMin: self::MIN_QUERIES,
            queryMax: $queryMax
        );
    }

    /**
     * @param list<PageAuditPage> $pages
     * @return list<PageAuditHistogramBar>
     */
    private function createHistogram(array $pages, PageAuditSummary $summary): array
    {
        $bars = [];
        $edgeCount = count(self::HISTOGRAM_EDGES);
        foreach (self::HISTOGRAM_EDGES as $edgeIndex => $fromMs) {
            $nextIndex = $edgeIndex + 1;
            $toMs = $nextIndex < $edgeCount ? self::HISTOGRAM_EDGES[$nextIndex] : null;
            $label = $this->rangeLabel($fromMs, $toMs);
            $bars[] = new PageAuditHistogramBar($label, $fromMs, $toMs);
        }

        foreach ($pages as $page) {
            foreach ($bars as $bar) {
                $isInside = $bar->contains($page->totalMs);
                if ($isInside) {
                    $bar->add($page->grade);

                    break;
                }
            }
        }

        $counts = array_map(static fn (PageAuditHistogramBar $bar): int => $bar->count, $bars);
        $maxCount = max(max($counts), 1);
        foreach ($bars as $bar) {
            $bar->calculate($maxCount);
            $bar->hasMedian = $pages !== [] && $bar->contains($summary->medianMs);
            $bar->hasP95 = $pages !== [] && $bar->contains($summary->p95Ms);
        }

        return $bars;
    }

    /**
     * @param list<int> $ticks
     * @return list<int>
     */
    private function ticks(array $ticks, float $maxValue): array
    {
        $result = [];
        foreach ($ticks as $tick) {
            $result[] = $tick;

            if ($tick >= $maxValue) {
                break;
            }
        }

        return $result;
    }

    private function xPosition(float $milliseconds, float $maxMs): float
    {
        $ratio = $this->logRatio($milliseconds, self::MIN_TIME_MS, $maxMs);

        return round($ratio * 100, 2);
    }

    private function yPosition(float $queries, float $maxQueries): float
    {
        $ratio = $this->logRatio($queries, self::MIN_QUERIES, $maxQueries);

        return round(100 - $ratio * 100, 2);
    }

    private function logRatio(
        float $value,
        int $minValue,
        float $maxValue
    ): float {
        $clamped = max($value, $minValue);
        $minLog = log10($minValue);
        $maxLog = log10(max($maxValue, $minValue + 1));
        $valueLog = log10($clamped);
        $ratio = ($valueLog - $minLog) / ($maxLog - $minLog);

        return min(max($ratio, 0.0), 1.0);
    }

    private function timeLabel(int $milliseconds): string
    {
        if ($milliseconds < self::MILLISECONDS_IN_SECOND) {
            return $milliseconds . ' ms';
        }

        $seconds = intdiv($milliseconds, self::MILLISECONDS_IN_SECOND);

        return $seconds . ' s';
    }

    private function rangeLabel(int $fromMs, ?int $toMs): string
    {
        $fromLabel = $this->timeLabel($fromMs);

        if ($toMs === null) {
            return '≥ ' . $fromLabel;
        }

        $toLabel = $this->timeLabel($toMs);

        if ($fromMs === 0) {
            return '< ' . $toLabel;
        }

        return $fromLabel . ' – ' . $toLabel;
    }
}
