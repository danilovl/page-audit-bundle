<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO\Chart;

readonly class PageAuditCharts
{
    /**
     * @param list<PageAuditSectionBar> $sections
     * @param list<PageAuditHistogramBar> $histogram
     */
    public function __construct(
        public array $sections,
        public int $hiddenSectionCount,
        public PageAuditScatterChart $scatter,
        public array $histogram
    ) {}
}
