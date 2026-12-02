<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\DTO\Chart\PageAuditCharts;

readonly class PageAuditRunView
{
    /**
     * @param list<PageAuditPage> $pages
     * @param list<string> $methods
     * @param list<PageAuditRouteGroup> $groups
     * @param list<PageAuditSkipReasonCount> $skipReasonCounts
     */
    public function __construct(
        public PageAuditRun $run,
        public PageAuditSummary $summary,
        public array $pages,
        public PageAuditRunFilter $filter,
        public array $methods,
        public array $groups,
        public PageAuditPagination $pagination,
        public int $matchedCount,
        public array $skipReasonCounts,
        public PageAuditCharts $charts
    ) {}
}
