<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditQuery,
    PageAuditServerMetrics
};
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;

trait PageAuditCacheTrait
{
    private function createFailingCache(): CacheItemPoolInterface
    {
        $exception = new RuntimeException('Cache is down.');
        $cachePool = $this->createStub(CacheItemPoolInterface::class);
        $cachePool->method('getItem')->willThrowException($exception);
        $cachePool->method('save')->willThrowException($exception);
        $cachePool->method('deleteItem')->willThrowException($exception);

        return $cachePool;
    }

    private function createMetrics(string $route = 'home', int $queryCount = 2): PageAuditServerMetrics
    {
        $query = new PageAuditQuery(
            sql: 'SELECT 1',
            count: $queryCount,
            totalMs: 1.5,
            maxMs: 1.0
        );

        return new PageAuditServerMetrics(
            route: $route,
            controller: 'App\Controller\HomeController::index',
            totalMs: 20.0,
            bootMs: 5.0,
            beforeControllerMs: 2.0,
            controllerMs: 10.0,
            memoryPeakBytes: 1_024,
            queryCount: $queryCount,
            queryTimeMs: 1.5,
            queries: [$query]
        );
    }
}
