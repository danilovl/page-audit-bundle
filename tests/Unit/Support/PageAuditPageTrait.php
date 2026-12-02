<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditPage
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditPageType,
    PageAuditUrlSource
};

trait PageAuditPageTrait
{
    /**
     * @param list<PageAuditIssue> $issues
     */
    private function createPage(
        int $index = 0,
        string $url = '/',
        string $route = 'home',
        PageAuditPageType $type = PageAuditPageType::PAGE,
        string $method = 'GET',
        int $statusCode = 200,
        float $totalMs = 100.0,
        float $serverMs = 50.0,
        int $queryCount = 0,
        float $queryTimeMs = 0.0,
        int $repeatedQueryCount = 0,
        int $maxQueryRepeat = 0,
        int $memoryPeakBytes = 0,
        int $sizeBytes = 0,
        ?string $error = null,
        PageAuditGrade $grade = PageAuditGrade::GOOD,
        array $issues = [],
        ?float $ttfbMs = null
    ): PageAuditPage {
        return new PageAuditPage(
            index: $index,
            url: $url,
            route: $route,
            type: $type,
            source: PageAuditUrlSource::ROUTE,
            method: $method,
            statusCode: $statusCode,
            contentType: 'text/html',
            redirectUrl: null,
            totalMs: $totalMs,
            ttfbMs: $ttfbMs ?? $totalMs,
            sizeBytes: $sizeBytes,
            gzipSizeBytes: $sizeBytes,
            elementCount: 0,
            scriptCount: 0,
            styleCount: 0,
            imageCount: 0,
            hasMetrics: true,
            serverMs: $serverMs,
            bootMs: 0.0,
            controllerMs: 0.0,
            queryCount: $queryCount,
            queryTimeMs: $queryTimeMs,
            repeatedQueryCount: $repeatedQueryCount,
            maxQueryRepeat: $maxQueryRepeat,
            slowestQueryMs: 0.0,
            memoryPeakBytes: $memoryPeakBytes,
            error: $error,
            grade: $grade,
            issues: $issues
        );
    }
}
