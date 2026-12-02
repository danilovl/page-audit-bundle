<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\Service\PageAuditWorkerMonitor;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditCacheTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class PageAuditWorkerMonitorTest extends TestCase
{
    use PageAuditCacheTrait;

    private ArrayAdapter $cachePool;

    private PageAuditWorkerMonitor $monitor;

    protected function setUp(): void
    {
        $this->cachePool = new ArrayAdapter;
        $this->monitor = new PageAuditWorkerMonitor($this->cachePool);
    }

    public function testBeatMakesWorkerAlive(): void
    {
        $this->monitor->beat('async');

        $lastSeen = $this->monitor->lastSeen('async');
        $isAlive = $this->monitor->isAlive('async');

        $this->assertNotNull($lastSeen);
        $this->assertEqualsWithDelta(time(), $lastSeen, 2);
        $this->assertTrue($isAlive);
    }

    public function testUnknownTransportIsNotAlive(): void
    {
        $lastSeen = $this->monitor->lastSeen('async');
        $isAlive = $this->monitor->isAlive('async');

        $this->assertNull($lastSeen);
        $this->assertFalse($isAlive);
    }

    public function testOldBeatIsNotAlive(): void
    {
        $oldBeat = time() - 120;
        $this->saveBeat('async', $oldBeat);

        $isAlive = $this->monitor->isAlive('async');
        $lastSeen = $this->monitor->lastSeen('async');

        $this->assertFalse($isAlive);
        $this->assertSame($oldBeat, $lastSeen);
    }

    public function testBeatIsThrottled(): void
    {
        $this->monitor->beat('async');
        $oldBeat = time() - 50;
        $this->saveBeat('async', $oldBeat);

        $this->monitor->beat('async');
        $lastSeen = $this->monitor->lastSeen('async');

        $this->assertSame($oldBeat, $lastSeen);
    }

    public function testTransportNameIsSanitized(): void
    {
        $this->monitor->beat('page audit/queue');

        $key = PageAuditConstant::CACHE_WORKER_PREFIX . 'page_audit_queue';
        $hasItem = $this->cachePool->hasItem($key);

        $this->assertTrue($hasItem);
    }

    public function testCacheIsWritable(): void
    {
        $isWritable = $this->monitor->isCacheWritable();

        $this->assertTrue($isWritable);
    }

    public function testFailingCacheIsNotWritable(): void
    {
        $cachePool = $this->createFailingCache();
        $monitor = new PageAuditWorkerMonitor($cachePool);

        $monitor->beat('async');
        $isWritable = $monitor->isCacheWritable();
        $lastSeen = $monitor->lastSeen('async');

        $this->assertFalse($isWritable);
        $this->assertNull($lastSeen);
    }

    private function saveBeat(string $transport, int $time): void
    {
        $key = PageAuditConstant::CACHE_WORKER_PREFIX . $transport;
        $item = $this->cachePool->getItem($key);
        $item->set($time);
        $this->cachePool->save($item);
    }
}
