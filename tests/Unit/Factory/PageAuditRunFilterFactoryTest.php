<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\PageAuditRunFilter;
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditSort,
    PageAuditStatusClass,
    PageAuditViewMode
};
use Danilovl\PageAuditBundle\Factory\PageAuditRunFilterFactory;
use Danilovl\PageAuditBundle\Model\PageAuditReportQuery;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunFilterFactoryTest extends TestCase
{
    private PageAuditRunFilterFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new PageAuditRunFilterFactory;
    }

    public function testEmptyQueryGivesDefaults(): void
    {
        $query = new PageAuditReportQuery;

        $filter = $this->factory->fromQuery($query);

        $this->assertSame(PageAuditSort::GRADE, $filter->sort);
        $this->assertNull($filter->grade);
        $this->assertNull($filter->type);
        $this->assertNull($filter->statusClass);
        $this->assertNull($filter->method);
        $this->assertNull($filter->search);
        $this->assertNull($filter->issue);
        $this->assertNull($filter->route);
        $this->assertNull($filter->section);
        $this->assertSame(PageAuditViewMode::PAGES, $filter->viewMode);
        $this->assertSame(1, $filter->pageNumber);
        $this->assertSame(PageAuditRunFilter::DEFAULT_PER_PAGE, $filter->perPage);
        $this->assertNull($filter->timeFromMs);
        $this->assertNull($filter->timeToMs);
    }

    public function testFullQueryIsMapped(): void
    {
        $query = new PageAuditReportQuery(
            sort: 'time',
            grade: 'critical',
            type: 'api',
            status: '5xx',
            issue: 'slow_query',
            route: ' product_list ',
            section: ' product ',
            view: 'sections',
            method: 'post',
            search: '  /products ',
            p: 3,
            limit: 100,
            timeFrom: 100,
            timeTo: 500
        );

        $filter = $this->factory->fromQuery($query);

        $this->assertSame(PageAuditSort::TIME, $filter->sort);
        $this->assertSame(PageAuditGrade::CRITICAL, $filter->grade);
        $this->assertSame(PageAuditPageType::API, $filter->type);
        $this->assertSame(PageAuditStatusClass::SERVER_ERROR, $filter->statusClass);
        $this->assertSame(PageAuditIssueType::SLOW_QUERY, $filter->issue);
        $this->assertSame('product_list', $filter->route);
        $this->assertSame('product', $filter->section);
        $this->assertSame(PageAuditViewMode::SECTIONS, $filter->viewMode);
        $this->assertSame('POST', $filter->method);
        $this->assertSame('/products', $filter->search);
        $this->assertSame(3, $filter->pageNumber);
        $this->assertSame(100, $filter->perPage);
        $this->assertSame(100, $filter->timeFromMs);
        $this->assertSame(500, $filter->timeToMs);
    }

    public function testUnknownValuesAreIgnored(): void
    {
        $query = new PageAuditReportQuery(
            sort: 'unknown',
            grade: 'bad',
            type: 'html',
            status: '6xx',
            issue: 'nothing',
            view: 'tree',
            search: '   '
        );

        $filter = $this->factory->fromQuery($query);

        $this->assertSame(PageAuditSort::GRADE, $filter->sort);
        $this->assertNull($filter->grade);
        $this->assertNull($filter->type);
        $this->assertNull($filter->statusClass);
        $this->assertNull($filter->issue);
        $this->assertSame(PageAuditViewMode::PAGES, $filter->viewMode);
        $this->assertNull($filter->search);
    }

    #[DataProvider('providePerPageCases')]
    public function testPerPage(int $limit, int $expected): void
    {
        $query = new PageAuditReportQuery(limit: $limit);

        $filter = $this->factory->fromQuery($query);

        $this->assertSame($expected, $filter->perPage);
    }

    public static function providePerPageCases(): Generator
    {
        yield 'allowed 25' => [25, 25];
        yield 'allowed 50' => [50, 50];
        yield 'all pages' => [0, 0];
        yield 'not allowed' => [30, PageAuditRunFilter::DEFAULT_PER_PAGE];
        yield 'negative' => [-1, PageAuditRunFilter::DEFAULT_PER_PAGE];
    }
}
