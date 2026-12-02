<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditPage,
    PageAuditRouteGroup
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditUrlSource
};
use PHPUnit\Framework\TestCase;

class PageAuditRouteGroupTest extends TestCase
{
    public function testAddCollectsMaximums(): void
    {
        $firstPage = $this->createPage(totalMs: 300.0, queryCount: 4, maxQueryRepeat: 3);
        $secondPage = $this->createPage(totalMs: 120.0, queryCount: 9, maxQueryRepeat: 1);
        $group = new PageAuditRouteGroup(label: 'product', firstPage: $firstPage);
        $group->add($firstPage);
        $group->add($secondPage);

        $this->assertSame(2, $group->pageCount);
        $this->assertSame(300.0, $group->maxMs);
        $this->assertSame(9, $group->maxQueries);
        $this->assertSame(3, $group->maxRepeat);
    }

    public function testGradeIsWorstPage(): void
    {
        $warningPage = $this->createPage(grade: PageAuditGrade::WARNING);
        $criticalPage = $this->createPage(grade: PageAuditGrade::CRITICAL);
        $goodPage = $this->createPage();
        $group = new PageAuditRouteGroup(label: 'product', firstPage: $warningPage);
        $group->add($warningPage);
        $group->add($criticalPage);
        $group->add($goodPage);

        $this->assertSame(PageAuditGrade::CRITICAL, $group->grade);
    }

    public function testAddCountsMethodsRoutesStatuses(): void
    {
        $listPage = $this->createPage(statusCode: 500);
        $listPostPage = $this->createPage(method: 'POST', statusCode: 302);
        $editPage = $this->createPage(route: 'product_edit', statusCode: 200);
        $group = new PageAuditRouteGroup(label: 'product', firstPage: $listPage);
        $group->add($listPage);
        $group->add($listPostPage);
        $group->add($editPage);

        $expectedStatuses = [
            200 => 1,
            302 => 1,
            500 => 1
        ];
        $this->assertSame(['GET' => 2, 'POST' => 1], $group->methodCounts);
        $this->assertSame(['product_list' => 2, 'product_edit' => 1], $group->routeCounts);
        $this->assertSame($expectedStatuses, $group->statusCounts);
        $this->assertSame(2, $group->getRouteCount());
    }

    public function testAddCountsIssuesByType(): void
    {
        $slowWarning = $this->createIssue(PageAuditIssueType::SLOW_RESPONSE, PageAuditGrade::WARNING);
        $slowCritical = $this->createIssue(PageAuditIssueType::SLOW_RESPONSE, PageAuditGrade::CRITICAL);
        $queries = $this->createIssue(PageAuditIssueType::MANY_QUERIES, PageAuditGrade::WARNING);
        $firstPage = $this->createPage(issues: [$slowWarning, $queries]);
        $secondPage = $this->createPage(issues: [$slowCritical]);
        $group = new PageAuditRouteGroup(label: 'product', firstPage: $firstPage);
        $group->add($firstPage);
        $group->add($secondPage);

        $slowCount = $group->issueCounts['slow_response'];
        $queryCount = $group->issueCounts['many_queries'];

        $this->assertSame(['slow_response', 'many_queries'], array_keys($group->issueCounts));
        $this->assertSame(1, $slowCount->warningCount);
        $this->assertSame(1, $slowCount->criticalCount);
        $this->assertSame(1, $queryCount->getTotal());
    }

    private function createIssue(PageAuditIssueType $type, PageAuditGrade $grade): PageAuditIssue
    {
        return new PageAuditIssue(type: $type, grade: $grade, value: '1');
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
