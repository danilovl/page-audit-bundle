<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO\Chart;

readonly class PageAuditScatterChart
{
    /**
     * @param list<PageAuditScatterPoint> $points
     * @param list<PageAuditAxisTick> $xTicks
     * @param list<PageAuditAxisTick> $yTicks
     */
    public function __construct(
        public array $points,
        public array $xTicks,
        public array $yTicks,
        public float $timeWarningX,
        public float $timeCriticalX,
        public float $queryWarningY,
        public float $queryCriticalY,
        public float $timeMin,
        public float $timeMax,
        public float $queryMin,
        public float $queryMax
    ) {}
}
