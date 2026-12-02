<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditPage
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditPageType,
    PageAuditUrlSource
};
use PHPUnit\Framework\TestCase;

class PageAuditPageTest extends TestCase
{
    public function testGetPageIsReadHtml(): void
    {
        $page = $this->createPage();

        $this->assertTrue($page->isRead());
        $this->assertFalse($page->isApi());
    }

    public function testPostApiIsWrite(): void
    {
        $page = $this->createPage(type: PageAuditPageType::API, method: 'POST');

        $this->assertFalse($page->isRead());
        $this->assertTrue($page->isApi());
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
