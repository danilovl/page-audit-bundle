<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditQuery,
    PageAuditServerMetrics
};
use PHPUnit\Framework\TestCase;

class PageAuditServerMetricsTest extends TestCase
{
    public function testQueryAggregates(): void
    {
        $singleQuery = new PageAuditQuery(sql: 'SELECT 1', count: 1, totalMs: 4.0, maxMs: 4.0);
        $repeatedQuery = new PageAuditQuery(sql: 'SELECT 2', count: 5, totalMs: 10.0, maxMs: 3.0);
        $twiceQuery = new PageAuditQuery(sql: 'SELECT 3', count: 2, totalMs: 12.5, maxMs: 9.5);
        $metrics = $this->createMetrics([$singleQuery, $repeatedQuery, $twiceQuery]);

        $this->assertSame(5, $metrics->repeatedQueryCount());
        $this->assertSame(5, $metrics->maxQueryRepeat());
        $this->assertSame(9.5, $metrics->slowestQueryMs());
    }

    public function testNoQueriesIsZero(): void
    {
        $metrics = $this->createMetrics([]);

        $this->assertSame(0, $metrics->repeatedQueryCount());
        $this->assertSame(0, $metrics->maxQueryRepeat());
        $this->assertSame(0.0, $metrics->slowestQueryMs());
    }

    /**
     * @param list<PageAuditQuery> $queries
     */
    private function createMetrics(array $queries): PageAuditServerMetrics
    {
        return new PageAuditServerMetrics(
            route: 'product_list',
            controller: 'ProductController::list',
            totalMs: 50.0,
            bootMs: 5.0,
            beforeControllerMs: 10.0,
            controllerMs: 35.0,
            memoryPeakBytes: 1_000_000,
            queryCount: count($queries),
            queryTimeMs: 0.0,
            queries: $queries
        );
    }
}
