<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditPage,
    PageAuditRunFilter
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditStatusClass,
    PageAuditUrlSource
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunFilterTest extends TestCase
{
    #[DataProvider('provideMatchesCases')]
    public function testMatches(PageAuditRunFilter $filter, bool $expected): void
    {
        $issue = new PageAuditIssue(
            type: PageAuditIssueType::SLOW_RESPONSE,
            grade: PageAuditGrade::WARNING,
            value: '700 ms'
        );
        $page = $this->createPage(
            url: '/api/products?page=2',
            route: 'api_product_list',
            type: PageAuditPageType::API,
            statusCode: 404,
            totalMs: 700.0,
            grade: PageAuditGrade::WARNING,
            issues: [$issue]
        );

        $this->assertSame($expected, $filter->matches($page));
    }

    public static function provideMatchesCases(): Generator
    {
        yield 'no filter' => [
            new PageAuditRunFilter,
            true
        ];
        yield 'grade match' => [
            new PageAuditRunFilter(grade: PageAuditGrade::WARNING),
            true
        ];
        yield 'grade mismatch' => [
            new PageAuditRunFilter(grade: PageAuditGrade::CRITICAL),
            false
        ];
        yield 'type match' => [
            new PageAuditRunFilter(type: PageAuditPageType::API),
            true
        ];
        yield 'type mismatch' => [
            new PageAuditRunFilter(type: PageAuditPageType::PAGE),
            false
        ];
        yield 'issue match' => [
            new PageAuditRunFilter(issue: PageAuditIssueType::SLOW_RESPONSE),
            true
        ];
        yield 'issue mismatch' => [
            new PageAuditRunFilter(issue: PageAuditIssueType::MANY_QUERIES),
            false
        ];
        yield 'status match' => [
            new PageAuditRunFilter(statusClass: PageAuditStatusClass::CLIENT_ERROR),
            true
        ];
        yield 'status mismatch' => [
            new PageAuditRunFilter(statusClass: PageAuditStatusClass::SUCCESS),
            false
        ];
        yield 'method match' => [
            new PageAuditRunFilter(method: 'GET'),
            true
        ];
        yield 'method mismatch' => [
            new PageAuditRunFilter(method: 'POST'),
            false
        ];
        yield 'route match' => [
            new PageAuditRunFilter(route: 'api_product_list'),
            true
        ];
        yield 'route mismatch' => [
            new PageAuditRunFilter(route: 'product_list'),
            false
        ];
        yield 'time from inclusive' => [
            new PageAuditRunFilter(timeFromMs: 700),
            true
        ];
        yield 'time from above' => [
            new PageAuditRunFilter(timeFromMs: 701),
            false
        ];
        yield 'time to exclusive' => [
            new PageAuditRunFilter(timeToMs: 700),
            false
        ];
        yield 'time to above' => [
            new PageAuditRunFilter(timeToMs: 701),
            true
        ];
        yield 'search url' => [
            new PageAuditRunFilter(search: 'page=2'),
            true
        ];
        yield 'search route' => [
            new PageAuditRunFilter(search: 'product_list'),
            true
        ];
        yield 'search mismatch' => [
            new PageAuditRunFilter(search: 'shop'),
            false
        ];
        yield 'all match' => [
            new PageAuditRunFilter(
                grade: PageAuditGrade::WARNING,
                type: PageAuditPageType::API,
                statusClass: PageAuditStatusClass::CLIENT_ERROR,
                method: 'GET',
                search: 'products',
                issue: PageAuditIssueType::SLOW_RESPONSE,
                route: 'api_product_list',
                timeFromMs: 500,
                timeToMs: 1_000
            ),
            true
        ];
        yield 'one mismatch' => [
            new PageAuditRunFilter(
                grade: PageAuditGrade::WARNING,
                type: PageAuditPageType::API,
                method: 'DELETE'
            ),
            false
        ];
    }

    /**
     * @param list<PageAuditIssue> $issues
     */
    private function createPage(
        string $url = '/products',
        string $route = 'product_list',
        PageAuditPageType $type = PageAuditPageType::PAGE,
        string $method = 'GET',
        int $statusCode = 200,
        float $totalMs = 100.0,
        int $queryCount = 5,
        int $maxQueryRepeat = 1,
        PageAuditGrade $grade = PageAuditGrade::GOOD,
        array $issues = []
    ): PageAuditPage {
        return new PageAuditPage(
            index: 0,
            url: $url,
            route: $route,
            type: $type,
            source: PageAuditUrlSource::ROUTE,
            method: $method,
            statusCode: $statusCode,
            contentType: 'text/html',
            redirectUrl: null,
            totalMs: $totalMs,
            ttfbMs: $totalMs,
            sizeBytes: 1_000,
            gzipSizeBytes: 300,
            elementCount: 100,
            scriptCount: 1,
            styleCount: 1,
            imageCount: 0,
            hasMetrics: true,
            serverMs: $totalMs,
            bootMs: 5.0,
            controllerMs: 50.0,
            queryCount: $queryCount,
            queryTimeMs: 1.0,
            repeatedQueryCount: 0,
            maxQueryRepeat: $maxQueryRepeat,
            slowestQueryMs: 1.0,
            memoryPeakBytes: 1_000_000,
            error: null,
            grade: $grade,
            issues: $issues
        );
    }
}
