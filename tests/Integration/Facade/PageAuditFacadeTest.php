<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Facade;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditPreflightCheck,
    PageAuditQuery,
    PageAuditRun,
    PageAuditServerMetrics
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditCheckStatus,
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditRunDriver,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\{
    PageAuditDatabaseRegistry,
    PageAuditRunStorage
};
use Danilovl\PageAuditBundle\Tests\Integration\Support\{
    PageAuditKernelTestCase,
    PageAuditStartRequestTrait
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditPageTrait;
use DateTimeImmutable;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;

class PageAuditFacadeTest extends PageAuditKernelTestCase
{
    use PageAuditPageTrait;
    use PageAuditStartRequestTrait;

    private PageAuditFacade $facade;

    private PageAuditRunStorage $runStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->facade = $this->service(PageAuditFacade::class);
        $this->runStorage = $this->service(PageAuditRunStorage::class);
    }

    public function testCreateRunsChainsRoles(): void
    {
        $request = $this->createStartRequest(['ROLE_ADMIN', 'ROLE_EDITOR', null]);

        $runs = $this->facade->createRuns($request);
        [$adminRun, $editorRun, $userRun] = $runs;
        $runIds = $this->runStorage->listIds();

        $this->assertCount(3, $runs);
        $this->assertNull($adminRun->previousRunId);
        $this->assertSame($adminRun->id, $editorRun->previousRunId);
        $this->assertSame($editorRun->id, $userRun->previousRunId);
        $this->assertSame('ROLE_EDITOR', $editorRun->role);
        $this->assertSame(self::ADMIN_EMAIL, $userRun->username);
        $this->assertSame([$userRun->id, $editorRun->id, $adminRun->id], $runIds);
    }

    public function testGetRunFromStorage(): void
    {
        $request = $this->createStartRequest();
        $runs = $this->facade->createRuns($request);
        $runId = $runs[0]->id;

        $run = $this->facade->getRun($runId);
        $missingRun = $this->facade->getRun('missing');

        $this->assertNotNull($run);
        $this->assertSame($runId, $run->id);
        $this->assertSame(PageAuditRunStatus::QUEUED, $run->status);
        $this->assertNull($missingRun);
    }

    public function testStalledRunIsFailed(): void
    {
        $request = $this->createStartRequest();
        $runs = $this->facade->createRuns($request);
        $run = $runs[0];
        $run->updatedAt = new DateTimeImmutable('-1 hour');
        $this->writeRun($run);

        $failedRun = $this->facade->getRun($run->id);
        $storedRun = $this->runStorage->get($run->id);

        $this->assertNotNull($failedRun);
        $this->assertSame(PageAuditRunStatus::FAILED, $failedRun->status);
        $this->assertNotNull($failedRun->error);
        $this->assertStringContainsString('600 s', $failedRun->error);
        $this->assertNotNull($failedRun->finishedAt);
        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunStatus::FAILED, $storedRun->status);
    }

    public function testWaitingRunIsNotStalled(): void
    {
        $request = $this->createStartRequest(['ROLE_ADMIN', null]);
        $runs = $this->facade->createRuns($request);
        $waitingRun = $runs[1];
        $waitingRun->updatedAt = new DateTimeImmutable('-1 hour');
        $this->writeRun($waitingRun);

        $run = $this->facade->getRun($waitingRun->id);

        $this->assertNotNull($run);
        $this->assertSame(PageAuditRunStatus::QUEUED, $run->status);
    }

    public function testDeleteRunsRemovesKnownRuns(): void
    {
        $request = $this->createStartRequest([null, null]);
        $runs = $this->facade->createRuns($request);
        [$firstRun, $secondRun] = $runs;

        $deletedIds = $this->facade->deleteRuns([$firstRun->id, 'missing']);
        $runIds = $this->runStorage->listIds();
        $deletedRun = $this->runStorage->get($firstRun->id);
        $isCancelRequested = $this->runStorage->isCancelRequested($firstRun->id);

        $this->assertSame([$firstRun->id], $deletedIds);
        $this->assertSame([$secondRun->id], $runIds);
        $this->assertNull($deletedRun);
        $this->assertTrue($isCancelRequested);
    }

    public function testClearFinishedKeepsActiveRuns(): void
    {
        $request = $this->createStartRequest([null, null, null, null]);
        $runs = $this->facade->createRuns($request);
        [$finishedRun, $cancelledRun, $failedRun, $queuedRun] = $runs;
        $finishedRun->status = PageAuditRunStatus::FINISHED;
        $cancelledRun->status = PageAuditRunStatus::CANCELLED;
        $failedRun->status = PageAuditRunStatus::FAILED;
        $this->runStorage->save($finishedRun, 60);
        $this->runStorage->save($cancelledRun, 60);
        $this->runStorage->save($failedRun, 60);

        $deletedIds = $this->facade->clearFinished();
        sort($deletedIds);
        $runIds = $this->runStorage->listIds();
        $expectedIds = [$finishedRun->id, $cancelledRun->id, $failedRun->id];
        sort($expectedIds);

        $this->assertSame($expectedIds, $deletedIds);
        $this->assertSame([$queuedRun->id], $runIds);
    }

    public function testFindNextRunId(): void
    {
        $request = $this->createStartRequest(['ROLE_ADMIN', null]);
        $runs = $this->facade->createRuns($request);
        [$firstRun, $secondRun] = $runs;

        $nextRunId = $this->facade->findNextRunId($firstRun->id);
        $lastNextRunId = $this->facade->findNextRunId($secondRun->id);
        $secondRun->status = PageAuditRunStatus::CANCELLED;
        $this->runStorage->save($secondRun, 60);
        $cancelledNextRunId = $this->facade->findNextRunId($firstRun->id);

        $this->assertSame($secondRun->id, $nextRunId);
        $this->assertNull($lastNextRunId);
        $this->assertNull($cancelledNextRunId);
    }

    public function testActiveRunIsDrivingRun(): void
    {
        $request = $this->createStartRequest(['ROLE_ADMIN', null]);
        $runs = $this->facade->createRuns($request);
        [$firstRun, $secondRun] = $runs;

        $activeRun = $this->facade->findActiveRun();
        $drivingRun = $this->facade->findDrivingRun($secondRun);

        $this->assertNotNull($activeRun);
        $this->assertSame($firstRun->id, $activeRun->id);
        $this->assertSame($firstRun->id, $drivingRun->id);
    }

    public function testListRunsInHistoryOrder(): void
    {
        $request = $this->createStartRequest([null, null]);
        $runs = $this->facade->createRuns($request);
        [$firstRun, $secondRun] = $runs;

        $listedRuns = $this->facade->listRuns();
        $listedIds = array_map(static fn (PageAuditRun $run): string => $run->id, $listedRuns);
        $runItems = $this->facade->listRunItems();

        $this->assertSame([$secondRun->id, $firstRun->id], $listedIds);
        $this->assertCount(2, $runItems);
    }

    public function testPreflightUsesPageDriver(): void
    {
        $preflight = $this->facade->getPreflight();
        $checks = [];
        foreach ($preflight->checks as $check) {
            $checkKey = $check->key;
            $checks[$checkKey] = $check;
        }

        $this->assertTrue($preflight->canStart());
        $this->assertSame(PageAuditRunDriver::PAGE, $preflight->driver);
        $this->assertNull($preflight->transport);
        $this->assertSame(['cache', 'run', 'messenger'], array_keys($checks));
        $this->assertCheck($checks['cache'], PageAuditCheckStatus::OK, 'page_audit.preflight.cache_ok');
        $this->assertCheck($checks['run'], PageAuditCheckStatus::WARNING, 'page_audit.preflight.run.page');
        $this->assertCheck($checks['messenger'], PageAuditCheckStatus::INFO, 'page_audit.preflight.messenger.no_transport');
        $this->assertTrue($checks['messenger']->isOptional);
    }

    public function testStartWithPageDriver(): void
    {
        $request = $this->createStartRequest(['ROLE_ADMIN', null]);

        $run = $this->facade->start($request);
        $storedRun = $this->runStorage->get($run->id);
        $runIds = $this->runStorage->listIds();

        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunDriver::PAGE, $storedRun->driver);
        $this->assertSame('ROLE_ADMIN', $storedRun->role);
        $this->assertCount(2, $runIds);
    }

    public function testFindingsAreCached(): void
    {
        $run = $this->createFinishedRun();
        $firstFindings = $this->facade->listFindings($run);
        $this->saveSlowQuery($run);

        $cachedFindings = $this->facade->listFindings($run);
        $this->runStorage->save($run, 60);
        $freshFindings = $this->facade->listFindings($run);

        $this->assertCount(1, $firstFindings);
        $this->assertCount(1, $cachedFindings);
        $this->assertCount(2, $freshFindings);
    }

    public function testActiveRunFindingsNotCached(): void
    {
        $run = $this->createFinishedRun();
        $run->status = PageAuditRunStatus::RUNNING;
        $this->facade->listFindings($run);
        $this->saveSlowQuery($run);

        $findings = $this->facade->listFindings($run);

        $this->assertCount(2, $findings);
    }

    public function testDeleteRemovesFindings(): void
    {
        $run = $this->createFinishedRun();
        $this->facade->listFindings($run);

        $this->facade->deleteRuns([$run->id]);

        $cachePool = $this->cachePool();
        $key = PageAuditConstant::CACHE_FINDINGS_PREFIX . $run->id;
        $item = $cachePool->getItem($key);
        $this->assertFalse($item->isHit());
    }

    public function testCleanupRemovesLeftovers(): void
    {
        $run = $this->createFinishedRun();
        $this->saveSlowQuery($run);
        $this->runStorage->saveIds([], 60);

        $cleanup = $this->facade->cleanupCache();

        $this->assertSame(0, $cleanup->reportCount);
        $this->assertSame(1, $cleanup->cleanedCount);
        $storedRun = $this->runStorage->get($run->id);
        $this->assertNull($storedRun);
        $metrics = $this->runStorage->getPageMetrics($run->id, 0);
        $this->assertNull($metrics);
        $registry = $this->runStorage->getRegistry();
        $this->assertSame([], $registry);
    }

    public function testCleanupWaitsForRunningRun(): void
    {
        $run = $this->createFinishedRun();
        $run->status = PageAuditRunStatus::RUNNING;
        $this->runStorage->save($run, 60);
        $this->runStorage->saveIds([], 60);

        $cleanup = $this->facade->cleanupCache();

        $this->assertSame(0, $cleanup->cleanedCount);
        $this->assertSame(1, $cleanup->waitingCount);
        $storedRun = $this->runStorage->get($run->id);
        $this->assertNotNull($storedRun);
    }

    public function testCleanupDropsMissingRuns(): void
    {
        $run = $this->createFinishedRun();
        $missingRunId = 'aaaaaaaaaaaaaaaaaaaaaaaa';
        $listedIds = [$missingRunId, $run->id];
        $this->runStorage->saveIds($listedIds, 60);
        $this->runStorage->savePageMetrics($missingRunId, 0, $this->createMetrics(), 60);

        $cleanup = $this->facade->cleanupCache();

        $this->assertSame(1, $cleanup->reportCount);
        $this->assertSame(1, $cleanup->cleanedCount);
        $storedIds = $this->runStorage->listIds();
        $this->assertSame([$run->id], $storedIds);
        $metrics = $this->runStorage->getPageMetrics($missingRunId, 0);
        $this->assertNull($metrics);
    }

    public function testCleanupKeepsListedRuns(): void
    {
        $run = $this->createFinishedRun();

        $cleanup = $this->facade->cleanupCache();

        $this->assertSame(1, $cleanup->reportCount);
        $this->assertSame(0, $cleanup->cleanedCount);
        $storedRun = $this->runStorage->get($run->id);
        $this->assertNotNull($storedRun);
    }

    public function testDeleteRemovesLegacyData(): void
    {
        $run = $this->createFinishedRun();
        $cachePool = $this->cachePool();
        $legacyKey = 'page_audit_findings_v1_' . $run->id;
        $legacyItem = $cachePool->getItem($legacyKey);
        $legacyItem->set([]);
        $cachePool->save($legacyItem);
        $sandbox = (string) $run->sandboxDatabase;
        $this->runStorage->setSandboxOwner($sandbox, $run->id, 60);

        $this->facade->deleteRuns([$run->id]);

        $legacyItem = $cachePool->getItem($legacyKey);
        $this->assertFalse($legacyItem->isHit());
        $isCancelRequested = $this->runStorage->isCancelRequested($run->id);
        $this->assertFalse($isCancelRequested);
        $registry = $this->runStorage->getRegistry();
        $this->assertSame([], $registry);
        $ownerId = $this->runStorage->getSandboxOwner($sandbox);
        $this->assertNull($ownerId);
    }

    public function testResetKeepsLockOfRunningRun(): void
    {
        $sandbox = $this->sandboxName();
        $runningRun = $this->createFinishedRun();
        $runningRun->status = PageAuditRunStatus::RUNNING;
        $this->runStorage->save($runningRun, 60);
        $this->runStorage->setSandboxOwner($sandbox, $runningRun->id, 60);

        $this->facade->resetCache();

        $ownerId = $this->runStorage->getSandboxOwner($sandbox);
        $this->assertSame($runningRun->id, $ownerId);
        $isCancelRequested = $this->runStorage->isCancelRequested($runningRun->id);
        $this->assertTrue($isCancelRequested);
    }

    public function testResetRemovesFinishedData(): void
    {
        $sandbox = $this->sandboxName();
        $run = $this->createFinishedRun();
        $this->saveSlowQuery($run);
        $this->runStorage->setSandboxOwner($sandbox, $run->id, 60);

        $this->facade->resetCache();

        $ownerId = $this->runStorage->getSandboxOwner($sandbox);
        $this->assertNull($ownerId);
        $storedRun = $this->runStorage->get($run->id);
        $this->assertNull($storedRun);
        $metrics = $this->runStorage->getPageMetrics($run->id, 0);
        $this->assertNull($metrics);
        $listedIds = $this->runStorage->listIds();
        $this->assertSame([], $listedIds);
        $registry = $this->runStorage->getRegistry();
        $this->assertSame([], $registry);
    }

    private function sandboxName(): string
    {
        $databaseRegistry = $this->service(PageAuditDatabaseRegistry::class);
        $databases = $databaseRegistry->all();

        return $databases[0]->sandboxName;
    }

    private function createFinishedRun(): PageAuditRun
    {
        $request = $this->createStartRequest();
        $runs = $this->facade->createRuns($request);
        $run = $runs[0];
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '500');
        $failedPage = $this->createPage(statusCode: 500, issues: [$statusIssue], error: 'Server error');
        $run->status = PageAuditRunStatus::FINISHED;
        $run->pages = [$failedPage];
        $this->runStorage->save($run, 60);

        return $run;
    }

    private function saveSlowQuery(PageAuditRun $run): void
    {
        $metrics = $this->createMetrics();
        $this->runStorage->savePageMetrics($run->id, 0, $metrics, 60);
    }

    private function createMetrics(): PageAuditServerMetrics
    {
        $query = new PageAuditQuery('SELECT * FROM product', 1, 5_000.0, 5_000.0);

        return new PageAuditServerMetrics(
            route: 'home',
            controller: null,
            totalMs: 5_000.0,
            bootMs: 1.0,
            beforeControllerMs: 1.0,
            controllerMs: 5_000.0,
            memoryPeakBytes: 0,
            queryCount: 1,
            queryTimeMs: 5_000.0,
            queries: [$query],
            externalCalls: []
        );
    }

    private function cachePool(): CacheItemPoolInterface
    {
        $cachePool = self::getContainer()->get('cache.app');
        if (!$cachePool instanceof CacheItemPoolInterface) {
            throw new RuntimeException('The cache pool is not available.');
        }

        return $cachePool;
    }

    private function assertCheck(
        PageAuditPreflightCheck $check,
        PageAuditCheckStatus $status,
        string $messageKey
    ): void {
        $this->assertSame($status, $check->status);
        $this->assertSame($messageKey, $check->messageKey);
    }

    private function writeRun(PageAuditRun $run): void
    {
        $cachePool = self::getContainer()->get('cache.app');
        if (!$cachePool instanceof CacheItemPoolInterface) {
            throw new RuntimeException('The cache pool is not available.');
        }

        $key = PageAuditConstant::CACHE_RUN_PREFIX . $run->id;
        $item = $cachePool->getItem($key);
        $item->set($run);
        $item->expiresAfter(60);
        $cachePool->save($item);
    }
}
