<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\PageAuditServerMetrics;
use Danilovl\PageAuditBundle\Service\PageAuditMetricsStorage;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditCacheTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class PageAuditMetricsStorageTest extends TestCase
{
    use PageAuditCacheTrait;

    private ArrayAdapter $cachePool;

    private PageAuditMetricsStorage $storage;

    protected function setUp(): void
    {
        $this->cachePool = new ArrayAdapter;
        $this->storage = new PageAuditMetricsStorage($this->cachePool);
    }

    public function testPullReturnsSavedMetrics(): void
    {
        $metrics = $this->createMetrics('product_list', 3);
        $this->storage->save('request-1', $metrics);

        $pulled = $this->storage->pull('request-1');

        $this->assertInstanceOf(PageAuditServerMetrics::class, $pulled);
        $this->assertSame('product_list', $pulled->route);
        $this->assertSame(3, $pulled->queryCount);
    }

    public function testPullRemovesMetrics(): void
    {
        $metrics = $this->createMetrics();
        $this->storage->save('request-1', $metrics);
        $this->storage->pull('request-1');

        $secondPull = $this->storage->pull('request-1');

        $this->assertNull($secondPull);
    }

    public function testPullOfUnknownRequest(): void
    {
        $pulled = $this->storage->pull('missing');

        $this->assertNull($pulled);
    }

    public function testPullIgnoresForeignValue(): void
    {
        $key = PageAuditConstant::CACHE_METRICS_PREFIX . 'request-1';
        $item = $this->cachePool->getItem($key);
        $item->set('not metrics');
        $this->cachePool->save($item);

        $pulled = $this->storage->pull('request-1');

        $this->assertNull($pulled);
    }

    public function testFailingCacheIsIgnored(): void
    {
        $cachePool = $this->createFailingCache();
        $storage = new PageAuditMetricsStorage($cachePool);
        $metrics = $this->createMetrics();

        $storage->save('request-1', $metrics);
        $pulled = $storage->pull('request-1');

        $this->assertNull($pulled);
    }
}
