<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditRun,
    PageAuditServerMetrics
};
use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Danilovl\PageAuditBundle\Service\PageAuditRunStorage;
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditCacheTrait,
    PageAuditPageTrait
};
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class PageAuditRunStorageTest extends TestCase
{
    use PageAuditCacheTrait;
    use PageAuditPageTrait;

    private const int TTL = 3_600;

    private ArrayAdapter $cachePool;

    private PageAuditRunStorage $storage;

    protected function setUp(): void
    {
        $this->cachePool = new ArrayAdapter;
        $this->storage = new PageAuditRunStorage($this->cachePool);
    }

    public function testSaveStoresRun(): void
    {
        $run = $this->createRun('run-1');
        $this->storage->save($run, self::TTL);

        $stored = $this->storage->get('run-1');

        $this->assertInstanceOf(PageAuditRun::class, $stored);
        $this->assertSame('run-1', $stored->id);
        $this->assertSame('admin', $stored->username);
    }

    public function testSaveUpdatesRunCounters(): void
    {
        $run = $this->createRun('run-1');
        $firstPage = $this->createPage(index: 0);
        $secondPage = $this->createPage(index: 1);
        $run->pages = [$firstPage, $secondPage];

        $this->storage->save($run, self::TTL);

        $this->assertNotNull($run->updatedAt);
        $this->assertSame(2, $run->processedCount);
    }

    public function testGetOfUnknownRun(): void
    {
        $stored = $this->storage->get('missing');

        $this->assertNull($stored);
    }

    public function testGetIgnoresForeignValue(): void
    {
        $key = PageAuditConstant::CACHE_RUN_PREFIX . 'run-1';
        $item = $this->cachePool->getItem($key);
        $item->set(['id' => 'run-1']);
        $this->cachePool->save($item);

        $stored = $this->storage->get('run-1');

        $this->assertNull($stored);
    }

    public function testListIdsKeepsOnlyStrings(): void
    {
        $item = $this->cachePool->getItem(PageAuditConstant::CACHE_RUN_LIST);
        $runIds = [
            'run-1',
            5,
            'run-2'
        ];
        $item->set($runIds);
        $this->cachePool->save($item);

        $ids = $this->storage->listIds();

        $this->assertSame(['run-1', 'run-2'], $ids);
    }

    public function testSaveIdsRoundTrip(): void
    {
        $this->storage->saveIds(['run-2', 'run-1'], self::TTL);

        $ids = $this->storage->listIds();

        $this->assertSame(['run-2', 'run-1'], $ids);
    }

    public function testListIdsWithoutData(): void
    {
        $ids = $this->storage->listIds();

        $this->assertSame([], $ids);
    }

    public function testPageMetricsRoundTrip(): void
    {
        $metrics = $this->createMetrics('product_show');
        $this->storage->savePageMetrics('run-1', 3, $metrics, self::TTL);

        $stored = $this->storage->getPageMetrics('run-1', 3);
        $otherPage = $this->storage->getPageMetrics('run-1', 4);

        $this->assertInstanceOf(PageAuditServerMetrics::class, $stored);
        $this->assertSame('product_show', $stored->route);
        $this->assertNull($otherPage);
    }

    public function testOpenApiRoundTrip(): void
    {
        $document = ['openapi' => '3.0.0'];
        $this->storage->saveOpenApi('run-1', $document, self::TTL);

        $stored = $this->storage->getOpenApi('run-1');
        $missing = $this->storage->getOpenApi('run-2');

        $this->assertSame($document, $stored);
        $this->assertNull($missing);
    }

    public function testDeleteRemovesRunData(): void
    {
        $run = $this->createRun('run-1');
        $page = $this->createPage(index: 7);
        $run->pages = [$page];
        $metrics = $this->createMetrics();
        $this->storage->save($run, self::TTL);
        $this->storage->savePageMetrics('run-1', 7, $metrics, self::TTL);
        $this->storage->saveOpenApi('run-1', ['openapi' => '3.0.0'], self::TTL);

        $this->storage->delete($run);

        $storedRun = $this->storage->get('run-1');
        $storedMetrics = $this->storage->getPageMetrics('run-1', 7);
        $storedOpenApi = $this->storage->getOpenApi('run-1');
        $this->assertNull($storedRun);
        $this->assertNull($storedMetrics);
        $this->assertNull($storedOpenApi);
    }

    public function testCancelRequestLifecycle(): void
    {
        $isRequestedBefore = $this->storage->isCancelRequested('run-1');
        $this->storage->requestCancel('run-1', self::TTL);
        $isRequested = $this->storage->isCancelRequested('run-1');
        $this->storage->clearCancel('run-1');
        $isRequestedAfter = $this->storage->isCancelRequested('run-1');

        $this->assertFalse($isRequestedBefore);
        $this->assertTrue($isRequested);
        $this->assertFalse($isRequestedAfter);
    }

    public function testLeaseBelongsToOneOwner(): void
    {
        $isFirstAcquired = $this->storage->acquireLease('run-1', 'token-a', self::TTL);
        $isRenewed = $this->storage->acquireLease('run-1', 'token-a', self::TTL);
        $isOtherAcquired = $this->storage->acquireLease('run-1', 'token-b', self::TTL);

        $this->assertTrue($isFirstAcquired);
        $this->assertTrue($isRenewed);
        $this->assertFalse($isOtherAcquired);
    }

    public function testReleaseLeaseOnlyByOwner(): void
    {
        $this->storage->acquireLease('run-1', 'token-a', self::TTL);

        $this->storage->releaseLease('run-1', 'token-b');
        $isTakenWhileOwned = $this->storage->acquireLease('run-1', 'token-b', self::TTL);
        $this->storage->releaseLease('run-1', 'token-a');
        $isTakenAfterRelease = $this->storage->acquireLease('run-1', 'token-b', self::TTL);

        $this->assertFalse($isTakenWhileOwned);
        $this->assertTrue($isTakenAfterRelease);
    }

    public function testSandboxOwnerLifecycle(): void
    {
        $ownerBefore = $this->storage->getSandboxOwner('app_page_audit');
        $this->storage->setSandboxOwner('app_page_audit', 'run-1', self::TTL);
        $this->storage->releaseSandboxOwner('app_page_audit', 'run-2');
        $ownerAfterForeignRelease = $this->storage->getSandboxOwner('app_page_audit');
        $this->storage->releaseSandboxOwner('app_page_audit', 'run-1');
        $ownerAfterRelease = $this->storage->getSandboxOwner('app_page_audit');

        $this->assertNull($ownerBefore);
        $this->assertSame('run-1', $ownerAfterForeignRelease);
        $this->assertNull($ownerAfterRelease);
    }

    public function testFailingCacheReadsNothing(): void
    {
        $cachePool = $this->createFailingCache();
        $storage = new PageAuditRunStorage($cachePool);

        $run = $storage->get('run-1');
        $ids = $storage->listIds();
        $owner = $storage->getSandboxOwner('app_page_audit');

        $this->assertNull($run);
        $this->assertSame([], $ids);
        $this->assertNull($owner);
    }

    private function createRun(string $id): PageAuditRun
    {
        $createdAt = new DateTimeImmutable('-1 minute');

        return new PageAuditRun(
            id: $id,
            status: PageAuditRunStatus::RUNNING,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 100,
            createdAt: $createdAt
        );
    }
}
