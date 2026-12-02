<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditPage,
    PageAuditRouteGroup,
    PageAuditRun,
    PageAuditRunFilter,
    PageAuditRunView,
    PageAuditSkipReasonCount
};
use Danilovl\PageAuditBundle\Helper\PageAuditPaginationHelper;
use Danilovl\PageAuditBundle\Service\PageAuditRouteNameResolver;
use Danilovl\PageAuditBundle\Enum\{
    PageAuditSort,
    PageAuditViewMode
};

readonly class PageAuditRunViewFactory
{
    public function __construct(
        private PageAuditSummaryFactory $pageAuditSummaryFactory,
        private PageAuditRouteNameResolver $pageAuditRouteNameResolver,
        private PageAuditChartFactory $pageAuditChartFactory
    ) {}

    public function create(PageAuditRun $run, PageAuditRunFilter $filter): PageAuditRunView
    {
        $type = $filter->type;
        $typePages = array_filter(
            $run->pages,
            static fn (PageAuditPage $page): bool => $type === null || $page->type === $type
        );
        $typePages = array_values($typePages);
        $summary = $this->pageAuditSummaryFactory->create($typePages);
        $charts = $this->pageAuditChartFactory->create($typePages, $summary);

        $pages = array_filter($typePages, fn (PageAuditPage $page): bool => $this->matches($filter, $page));
        $pages = array_values($pages);
        usort($pages, $this->comparator($filter->sort));

        $methods = [];
        foreach ($run->pages as $page) {
            $method = $page->method;
            $methods[$method] = true;
        }

        $methodNames = array_keys($methods);
        sort($methodNames);

        $matchedCount = count($pages);
        $isRouteView = $filter->viewMode->isGrouped();
        $groups = $isRouteView ? $this->group($pages, $filter->viewMode) : [];
        $itemCount = $isRouteView ? count($groups) : $matchedCount;
        $pagination = PageAuditPaginationHelper::create($filter->pageNumber, $filter->perPage, $itemCount);
        $pageSlice = $isRouteView ? [] : PageAuditPaginationHelper::slice($pagination, $pages);
        $groupSlice = $isRouteView ? PageAuditPaginationHelper::slice($pagination, $groups) : [];
        $skipReasonCounts = $this->countSkipReasons($run);

        return new PageAuditRunView(
            run: $run,
            summary: $summary,
            pages: $pageSlice,
            filter: $filter,
            methods: $methodNames,
            groups: $groupSlice,
            pagination: $pagination,
            matchedCount: $matchedCount,
            skipReasonCounts: $skipReasonCounts,
            charts: $charts
        );
    }

    private function matches(PageAuditRunFilter $filter, PageAuditPage $page): bool
    {
        $isMatch = $filter->matches($page);

        if (!$isMatch || $filter->section === null) {
            return $isMatch;
        }

        $section = $this->pageAuditRouteNameResolver->section($page->route);

        return $section === $filter->section;
    }

    /**
     * @param list<PageAuditPage> $pages
     * @return list<PageAuditRouteGroup>
     */
    private function group(array $pages, PageAuditViewMode $viewMode): array
    {
        $groups = [];
        foreach ($pages as $page) {
            $isSectionView = $viewMode === PageAuditViewMode::SECTIONS;
            $label = $isSectionView ? $this->pageAuditRouteNameResolver->section($page->route) : $page->route;
            $key = $isSectionView ? $label : $page->method . ' ' . $label;
            $group = $groups[$key] ?? new PageAuditRouteGroup($label, $page);
            $group->add($page);
            $groups[$key] = $group;
        }

        return array_values($groups);
    }

    /**
     * @return list<PageAuditSkipReasonCount>
     */
    private function countSkipReasons(PageAuditRun $run): array
    {
        $counts = [];
        foreach ($run->skippedRoutes as $skippedRoute) {
            $reasonKey = $skippedRoute->reason->value;
            $count = $counts[$reasonKey] ?? new PageAuditSkipReasonCount($skippedRoute->reason);
            $count->count++;
            $counts[$reasonKey] = $count;
        }

        usort($counts, static fn (PageAuditSkipReasonCount $left, PageAuditSkipReasonCount $right): int => $right->count <=> $left->count);

        return $counts;
    }

    /**
     * @return callable(PageAuditPage, PageAuditPage): int
     */
    private function comparator(PageAuditSort $sort): callable
    {
        return match ($sort) {
            PageAuditSort::GRADE => static fn (PageAuditPage $left, PageAuditPage $right): int => [$right->grade->weight(), $right->totalMs] <=> [$left->grade->weight(), $left->totalMs],
            PageAuditSort::TIME => static fn (PageAuditPage $left, PageAuditPage $right): int => $right->totalMs <=> $left->totalMs,
            PageAuditSort::SERVER_TIME => static fn (PageAuditPage $left, PageAuditPage $right): int => $right->serverMs <=> $left->serverMs,
            PageAuditSort::QUERIES => static fn (PageAuditPage $left, PageAuditPage $right): int => $right->queryCount <=> $left->queryCount,
            PageAuditSort::REPEATED => static fn (PageAuditPage $left, PageAuditPage $right): int => $right->maxQueryRepeat <=> $left->maxQueryRepeat,
            PageAuditSort::QUERY_TIME => static fn (PageAuditPage $left, PageAuditPage $right): int => $right->queryTimeMs <=> $left->queryTimeMs,
            PageAuditSort::MEMORY => static fn (PageAuditPage $left, PageAuditPage $right): int => $right->memoryPeakBytes <=> $left->memoryPeakBytes,
            PageAuditSort::SIZE => static fn (PageAuditPage $left, PageAuditPage $right): int => $right->sizeBytes <=> $left->sizeBytes,
            PageAuditSort::URL => static fn (PageAuditPage $left, PageAuditPage $right): int => $left->url <=> $right->url,
            PageAuditSort::ORDER => static fn (PageAuditPage $left, PageAuditPage $right): int => $left->index <=> $right->index
        };
    }
}
