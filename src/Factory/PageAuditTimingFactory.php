<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditPage,
    PageAuditServerMetrics,
    PageAuditTimingRow,
    PageAuditTimingSegment
};

readonly class PageAuditTimingFactory
{
    private const string ROW_KEY_PREFIX = 'page_audit.timing_row.';

    /**
     * @return list<PageAuditTimingSegment>
     */
    public function create(PageAuditPage $page, ?PageAuditServerMetrics $metrics): array
    {
        $totalMs = max($page->totalMs, 0.0);

        if ($metrics === null || $totalMs <= 0.0) {
            return [];
        }

        $serverMs = $metrics->bootMs + $metrics->beforeControllerMs + $metrics->controllerMs;
        $networkMs = max($totalMs - $serverMs, 0.0);
        $parts = [
            'page_audit.timing_boot' => ['boot', $metrics->bootMs],
            'page_audit.timing_routing' => ['routing', $metrics->beforeControllerMs],
            'page_audit.timing_controller' => ['controller', $metrics->controllerMs],
            'page_audit.timing_network' => ['network', $networkMs]
        ];

        $baseMs = max($serverMs + $networkMs, 0.001);
        $segments = [];
        foreach ($parts as $labelKey => [$tone, $milliseconds]) {
            $percent = $milliseconds / $baseMs * 100;
            $segments[] = new PageAuditTimingSegment(
                labelKey: $labelKey,
                tone: $tone,
                milliseconds: round($milliseconds, 2),
                percent: round($percent, 1)
            );
        }

        return $segments;
    }

    /**
     * @return list<PageAuditTimingRow>
     */
    public function createRows(PageAuditPage $page, ?PageAuditServerMetrics $metrics): array
    {
        $totalMs = max($page->totalMs, 0.0);

        if ($metrics === null || $totalMs <= 0.0) {
            return [];
        }

        $routingStartMs = $metrics->bootMs;
        $controllerStartMs = $routingStartMs + $metrics->beforeControllerMs;
        $serverMs = $controllerStartMs + $metrics->controllerMs;
        $ttfbMs = max($page->ttfbMs, 0.0);
        $parts = [
            ['boot', 'boot', 0.0, $metrics->bootMs],
            ['routing', 'routing', $routingStartMs, $metrics->beforeControllerMs],
            ['controller', 'controller', $controllerStartMs, $metrics->controllerMs]
        ];

        if ($ttfbMs > 0.0) {
            $firstByteMs = max($ttfbMs, $serverMs);
            $downloadMs = max($totalMs - $firstByteMs, 0.0);
            $parts[] = ['first_byte', 'network', $serverMs, $firstByteMs - $serverMs];
            $parts[] = ['download', 'download', $firstByteMs, $downloadMs];
        } else {
            $networkMs = max($totalMs - $serverMs, 0.0);
            $parts[] = ['network', 'network', $serverMs, $networkMs];
        }

        $baseMs = 0.0;
        foreach ($parts as [, , $startMs, $milliseconds]) {
            $baseMs = max($baseMs, $startMs + $milliseconds);
        }

        $baseMs = max($baseMs, 0.001);
        $rows = [];
        foreach ($parts as [$name, $tone, $startMs, $milliseconds]) {
            $offsetPercent = $startMs / $baseMs * 100;
            $percent = $milliseconds / $baseMs * 100;
            $labelKey = self::ROW_KEY_PREFIX . $name;
            $helpKey = $labelKey . '_help';
            $rows[] = new PageAuditTimingRow(
                labelKey: $labelKey,
                helpKey: $helpKey,
                tone: $tone,
                startMs: round($startMs, 2),
                milliseconds: round($milliseconds, 2),
                offsetPercent: round($offsetPercent, 1),
                percent: round($percent, 1)
            );
        }

        return $rows;
    }
}
