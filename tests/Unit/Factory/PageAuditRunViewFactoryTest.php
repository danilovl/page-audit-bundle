<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditPage,
    PageAuditRouteGroup,
    PageAuditRun,
    PageAuditRunFilter,
    PageAuditSkippedRoute,
    PageAuditSkipReasonCount
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditRunStatus,
    PageAuditSkipReason,
    PageAuditSort,
    PageAuditStatusClass,
    PageAuditViewMode
};
use Danilovl\PageAuditBundle\Factory\{
    PageAuditChartFactory,
    PageAuditRunViewFactory,
    PageAuditSummaryFactory
};
use Danilovl\PageAuditBundle\Service\PageAuditRouteNameResolver;
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditPageTrait,
    PageAuditSettingsTrait
};
use DateTimeImmutable;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunViewFactoryTest extends TestCase
{
    use PageAuditPageTrait;
    use PageAuditSettingsTrait;

    private PageAuditRunViewFactory $factory;

    protected function setUp(): void
    {
        $settings = $this->createSettings();
        $resolver = new PageAuditRouteNameResolver($settings);
        $summaryFactory = new PageAuditSummaryFactory;
        $chartFactory = new PageAuditChartFactory($settings, $resolver);
        $this->factory = new PageAuditRunViewFactory($summaryFactory, $resolver, $chartFactory);
    }

    public function testDefaultViewSortsByGrade(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter;

        $view = $this->factory->create($run, $filter);

        $indexes = $this->pageIndexes($view->pages);
        $this->assertSame([3, 2, 4, 0, 1], $indexes);
        $this->assertSame(5, $view->matchedCount);
        $this->assertSame(5, $view->summary->pageCount);
        $this->assertSame(['GET', 'POST'], $view->methods);
        $this->assertSame([], $view->groups);
        $this->assertSame($run, $view->run);
        $this->assertSame($filter, $view->filter);
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('provideSortCases')]
    public function testSort(PageAuditSort $sort, array $expected): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(sort: $sort);

        $view = $this->factory->create($run, $filter);

        $indexes = $this->pageIndexes($view->pages);
        $this->assertSame($expected, $indexes);
    }

    public function testTypeFilterChangesSummary(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(type: PageAuditPageType::API);

        $view = $this->factory->create($run, $filter);

        $indexes = $this->pageIndexes($view->pages);
        $this->assertSame([4], $indexes);
        $this->assertSame(1, $view->summary->pageCount);
        $this->assertSame(['GET', 'POST'], $view->methods);
    }

    public function testFiltersKeepFullSummary(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(
            sort: PageAuditSort::ORDER,
            statusClass: PageAuditStatusClass::SUCCESS,
            method: 'GET',
            search: 'product'
        );

        $view = $this->factory->create($run, $filter);

        $indexes = $this->pageIndexes($view->pages);
        $this->assertSame([0, 1], $indexes);
        $this->assertSame(2, $view->matchedCount);
        $this->assertSame(5, $view->summary->pageCount);
    }

    public function testSectionFilter(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(sort: PageAuditSort::ORDER, section: 'order');

        $view = $this->factory->create($run, $filter);

        $indexes = $this->pageIndexes($view->pages);
        $this->assertSame([2, 3, 4], $indexes);
    }

    public function testIssueFilter(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(issue: PageAuditIssueType::STATUS);

        $view = $this->factory->create($run, $filter);

        $indexes = $this->pageIndexes($view->pages);
        $this->assertSame([3], $indexes);
    }

    public function testRouteViewGroupsByMethod(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(sort: PageAuditSort::ORDER, viewMode: PageAuditViewMode::ROUTES);

        $view = $this->factory->create($run, $filter);

        $labels = array_map(static fn (PageAuditRouteGroup $group): string => $group->label, $view->groups);
        $this->assertSame(['product_list', 'product_show', 'order_list', 'order_create', 'api_order_list'], $labels);
        $this->assertSame([], $view->pages);
        $this->assertSame(5, $view->pagination->totalCount);
    }

    public function testSectionViewGroupsBySection(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(sort: PageAuditSort::ORDER, viewMode: PageAuditViewMode::SECTIONS);

        $view = $this->factory->create($run, $filter);

        $labels = array_map(static fn (PageAuditRouteGroup $group): string => $group->label, $view->groups);
        $this->assertSame(['product', 'order'], $labels);
        $orderGroup = $view->groups[1];
        $this->assertSame(3, $orderGroup->pageCount);
        $this->assertSame(3, $orderGroup->getRouteCount());
        $this->assertSame(PageAuditGrade::CRITICAL, $orderGroup->grade);
    }

    public function testPagesArePaginated(): void
    {
        $run = $this->createRun();
        $filter = new PageAuditRunFilter(sort: PageAuditSort::ORDER, pageNumber: 2, perPage: 2);

        $view = $this->factory->create($run, $filter);

        $indexes = $this->pageIndexes($view->pages);
        $this->assertSame([2, 3], $indexes);
        $this->assertSame(3, $view->pagination->pageCount);
        $this->assertSame(2, $view->pagination->pageNumber);
        $this->assertSame(5, $view->matchedCount);
    }

    public function testSkipReasonsCountedAndSorted(): void
    {
        $run = $this->createRun();
        $run->skippedRoutes = [
            new PageAuditSkippedRoute('a', '/a', PageAuditSkipReason::NO_RECORDS),
            new PageAuditSkippedRoute('b', '/b', PageAuditSkipReason::FORBIDDEN),
            new PageAuditSkippedRoute('c', '/c', PageAuditSkipReason::FORBIDDEN)
        ];
        $filter = new PageAuditRunFilter;

        $view = $this->factory->create($run, $filter);

        $reasons = array_map(static fn (PageAuditSkipReasonCount $count): PageAuditSkipReason => $count->reason, $view->skipReasonCounts);
        $counts = array_map(static fn (PageAuditSkipReasonCount $count): int => $count->count, $view->skipReasonCounts);
        $this->assertSame([PageAuditSkipReason::FORBIDDEN, PageAuditSkipReason::NO_RECORDS], $reasons);
        $this->assertSame([2, 1], $counts);
    }

    public static function provideSortCases(): Generator
    {
        yield 'time' => [
            PageAuditSort::TIME,
            [3, 0, 2, 4, 1]
        ];
        yield 'server time' => [
            PageAuditSort::SERVER_TIME,
            [1, 0, 2, 3, 4]
        ];
        yield 'queries' => [
            PageAuditSort::QUERIES,
            [2, 0, 1, 3, 4]
        ];
        yield 'repeated' => [
            PageAuditSort::REPEATED,
            [4, 3, 0, 1, 2]
        ];
        yield 'query time' => [
            PageAuditSort::QUERY_TIME,
            [0, 3, 1, 2, 4]
        ];
        yield 'memory' => [
            PageAuditSort::MEMORY,
            [2, 1, 0, 3, 4]
        ];
        yield 'size' => [
            PageAuditSort::SIZE,
            [3, 4, 0, 1, 2]
        ];
        yield 'url' => [
            PageAuditSort::URL,
            [4, 2, 3, 0, 1]
        ];
        yield 'order' => [
            PageAuditSort::ORDER,
            [0, 1, 2, 3, 4]
        ];
    }

    private function createRun(): PageAuditRun
    {
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '500');
        $pages = [
            $this->createPage(
                index: 0,
                url: '/products',
                route: 'product_list',
                totalMs: 400.0,
                serverMs: 30.0,
                queryCount: 10,
                queryTimeMs: 9.0,
                maxQueryRepeat: 2,
                memoryPeakBytes: 300,
                sizeBytes: 300
            ),
            $this->createPage(
                index: 1,
                url: '/products/1',
                route: 'product_show',
                totalMs: 100.0,
                serverMs: 90.0,
                queryCount: 5,
                queryTimeMs: 5.0,
                maxQueryRepeat: 1,
                memoryPeakBytes: 400,
                sizeBytes: 200
            ),
            $this->createPage(
                index: 2,
                url: '/orders',
                route: 'order_list',
                totalMs: 300.0,
                serverMs: 20.0,
                queryCount: 40,
                queryTimeMs: 4.0,
                memoryPeakBytes: 500,
                sizeBytes: 100,
                grade: PageAuditGrade::WARNING
            ),
            $this->createPage(
                index: 3,
                url: '/orders/new',
                route: 'order_create',
                method: 'POST',
                statusCode: 500,
                totalMs: 900.0,
                serverMs: 10.0,
                queryCount: 1,
                queryTimeMs: 7.0,
                maxQueryRepeat: 3,
                memoryPeakBytes: 200,
                sizeBytes: 900,
                grade: PageAuditGrade::CRITICAL,
                issues: [$statusIssue]
            ),
            $this->createPage(
                index: 4,
                url: '/api/orders',
                route: 'api_order_list',
                type: PageAuditPageType::API,
                totalMs: 200.0,
                serverMs: 5.0,
                queryTimeMs: 1.0,
                maxQueryRepeat: 9,
                memoryPeakBytes: 100,
                sizeBytes: 800,
                grade: PageAuditGrade::WARNING
            )
        ];

        $createdAt = new DateTimeImmutable('2026-01-01 10:00:00');

        return new PageAuditRun(
            id: 'run-1',
            status: PageAuditRunStatus::FINISHED,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 100,
            createdAt: $createdAt,
            pages: $pages
        );
    }

    /**
     * @param list<PageAuditPage> $pages
     * @return list<int>
     */
    private function pageIndexes(array $pages): array
    {
        return array_map(static fn (PageAuditPage $page): int => $page->index, $pages);
    }
}
