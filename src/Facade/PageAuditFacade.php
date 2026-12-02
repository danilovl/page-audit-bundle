<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Facade;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditCacheCleanup,
    PageAuditCacheEntry,
    PageAuditCachedFindings,
    PageAuditCoverage,
    PageAuditFinding,
    PageAuditPreflight,
    PageAuditRun,
    PageAuditRunFilter,
    PageAuditRunListItem,
    PageAuditRunView,
    PageAuditServerMetrics,
    PageAuditSettings,
    PageAuditStartRequest
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditFindingKind,
    PageAuditRunDriver,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Factory\{
    PageAuditFindingFactory,
    PageAuditRunViewFactory,
    PageAuditSummaryFactory
};
use Danilovl\PageAuditBundle\Helper\PageAuditSqlHelper;
use Danilovl\PageAuditBundle\Model\PageAuditCrawlMessage;
use Danilovl\PageAuditBundle\Service\{
    PageAuditCrawler,
    PageAuditDatabaseRegistry,
    PageAuditPreflightService,
    PageAuditProcessLauncher,
    PageAuditRunStorage
};
use DateTimeImmutable;
use LogicException;
use ReflectionClass;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

readonly class PageAuditFacade
{
    private const array FINDINGS_CODE_CLASSES = [
        PageAuditFindingFactory::class,
        PageAuditFinding::class,
        PageAuditCachedFindings::class,
        PageAuditFindingKind::class,
        PageAuditSqlHelper::class
    ];

    public function __construct(
        private PageAuditCrawler $pageAuditCrawler,
        private PageAuditRunStorage $pageAuditRunStorage,
        private PageAuditRunViewFactory $pageAuditRunViewFactory,
        private PageAuditSettings $settings,
        private PageAuditSummaryFactory $pageAuditSummaryFactory,
        private ?MessageBusInterface $messageBus,
        private PageAuditPreflightService $pageAuditPreflightService,
        private PageAuditProcessLauncher $pageAuditProcessLauncher,
        private PageAuditFindingFactory $pageAuditFindingFactory,
        private PageAuditDatabaseRegistry $pageAuditDatabaseRegistry
    ) {}

    public function getSettings(): PageAuditSettings
    {
        return $this->settings;
    }

    /**
     * @return list<PageAuditRun>
     */
    public function listRuns(): array
    {
        $runs = [];
        $ids = $this->pageAuditRunStorage->listIds();
        foreach ($ids as $id) {
            $run = $this->getRun($id);
            if ($run !== null) {
                $runs[] = $run;
            }
        }

        return $runs;
    }

    /**
     * @return list<PageAuditRunListItem>
     */
    public function listRunItems(): array
    {
        $items = [];
        $runs = $this->listRuns();
        foreach ($runs as $run) {
            $summary = $this->pageAuditSummaryFactory->create($run->pages);
            $items[] = new PageAuditRunListItem($run, $summary);
        }

        return $items;
    }

    public function getRun(string $runId): ?PageAuditRun
    {
        $run = $this->pageAuditRunStorage->get($runId);
        if ($run !== null) {
            $this->failStalled($run);
        }

        return $run;
    }

    public function findActiveRun(): ?PageAuditRun
    {
        $runs = $this->listRuns();
        $runs = array_reverse($runs);
        foreach ($runs as $run) {
            if ($run->status->isActive()) {
                return $this->findDrivingRun($run);
            }
        }

        return null;
    }

    private function failStalled(PageAuditRun $run): void
    {
        $isStalled = $run->isStalled($this->settings->stalledSeconds);
        if (!$isStalled) {
            return;
        }

        $run->status = PageAuditRunStatus::FAILED;
        $error = sprintf('The run was not updated for more than %d s: the worker, the console command or the page that drives the run was stopped.', $this->settings->stalledSeconds);
        $run->error = $error;
        $run->finishedAt = new DateTimeImmutable;
        $this->pageAuditRunStorage->save($run, $this->settings->ttlSeconds);
    }

    public function getRunView(PageAuditRun $run, PageAuditRunFilter $filter): PageAuditRunView
    {
        return $this->pageAuditRunViewFactory->create($run, $filter);
    }

    public function getPageMetrics(PageAuditRun $run, int $index): ?PageAuditServerMetrics
    {
        return $this->pageAuditRunStorage->getPageMetrics($run->id, $index);
    }

    /**
     * @return list<PageAuditFinding>
     */
    public function listFindings(PageAuditRun $run): array
    {
        $isActive = $run->status->isActive();
        $fingerprint = $this->findingsFingerprint($run);
        $cachedFindings = $isActive ? null : $this->pageAuditRunStorage->getFindings($run->id, $fingerprint);
        if ($cachedFindings !== null) {
            return $cachedFindings;
        }

        $metricsByIndex = [];
        foreach ($run->pages as $page) {
            $pageIndex = $page->index;
            $metrics = $this->pageAuditRunStorage->getPageMetrics($run->id, $pageIndex);
            if ($metrics !== null) {
                $metricsByIndex[$pageIndex] = $metrics;
            }
        }

        $findings = $this->pageAuditFindingFactory->createForRun($run, $metricsByIndex);

        if (!$isActive) {
            $this->pageAuditRunStorage->saveFindings(
                runId: $run->id,
                fingerprint: $fingerprint,
                findings: $findings,
                ttl: $this->settings->ttlSeconds
            );
        }

        return $findings;
    }

    public function getCoverage(PageAuditRun $run): PageAuditCoverage
    {
        return $this->pageAuditFindingFactory->createCoverage($run);
    }

    /**
     * @return list<PageAuditRun>
     */
    public function createRuns(PageAuditStartRequest $request): array
    {
        $runs = [];
        $previousRunId = null;
        foreach ($request->roles as $role) {
            $run = $this->pageAuditCrawler->create($request, $role, $previousRunId);
            $runs[] = $run;
            $previousRunId = $run->id;
        }

        return $runs;
    }

    public function getPreflight(): PageAuditPreflight
    {
        return $this->pageAuditPreflightService->check();
    }

    public function start(PageAuditStartRequest $request): PageAuditRun
    {
        $preflight = $this->pageAuditPreflightService->check();
        if (!$preflight->canStart()) {
            throw new LogicException('The run cannot start: the page audit cache pool is not writable.');
        }

        $driverRequest = $request->withDriver($preflight->driver, $preflight->transport);
        $runs = $this->createRuns($driverRequest);
        $firstRun = $runs[0] ?? null;
        if ($firstRun === null) {
            throw new LogicException('No run was created.');
        }

        $this->drive($firstRun, $runs);

        return $firstRun;
    }

    public function dispatchNext(string $runId): void
    {
        $nextRunId = $this->findNextRunId($runId);
        if ($nextRunId !== null) {
            $this->dispatch($nextRunId);
        }
    }

    public function findNextRunId(string $runId): ?string
    {
        $runs = $this->listRuns();
        foreach ($runs as $run) {
            $isNext = $run->previousRunId === $runId && $run->status->isActive();
            if ($isNext) {
                return $run->id;
            }
        }

        return null;
    }

    public function findDrivingRun(PageAuditRun $run): PageAuditRun
    {
        $current = $run;
        $guard = 0;
        while ($guard < 100) {
            $isWaiting = $this->pageAuditCrawler->isWaiting($current);
            $previousRun = $isWaiting && $current->previousRunId !== null ? $this->getRun($current->previousRunId) : null;
            if ($previousRun === null) {
                return $current;
            }

            $current = $previousRun;
            $guard++;
        }

        return $current;
    }

    public function resume(PageAuditRun $run): void
    {
        $preflight = $this->pageAuditPreflightService->check();
        $run->driver = $preflight->driver;
        $run->transport = $preflight->transport;
        $this->pageAuditCrawler->resume($run);
        $this->drive($run, [$run]);
    }

    public function dispatch(string $runId): void
    {
        $run = $this->pageAuditRunStorage->get($runId);
        $transport = $run?->transport;
        $isWorkerDriven = $run !== null && $run->driver === PageAuditRunDriver::WORKER;

        if ($transport === null || !$isWorkerDriven || $this->messageBus === null) {
            return;
        }

        $message = new PageAuditCrawlMessage($runId);
        $stamp = new TransportNamesStamp([$transport]);
        $this->messageBus->dispatch($message, [$stamp]);
    }

    public function tick(PageAuditRun $run): void
    {
        $drivingRun = $this->findDrivingRun($run);
        $isTickMode = $drivingRun->isPageDriven();

        if ($isTickMode && $drivingRun->status->isActive()) {
            $this->pageAuditCrawler->process($drivingRun->id, true);
        }
    }

    /**
     * @param list<PageAuditRun> $runs
     */
    private function drive(PageAuditRun $firstRun, array $runs): void
    {
        if ($firstRun->driver === PageAuditRunDriver::WORKER) {
            $this->dispatch($firstRun->id);

            return;
        }

        if ($firstRun->driver !== PageAuditRunDriver::PROCESS) {
            return;
        }

        $isLaunched = $this->pageAuditProcessLauncher->launch($firstRun->id);
        if ($isLaunched) {
            return;
        }

        foreach ($runs as $run) {
            $run->driver = PageAuditRunDriver::PAGE;
            $this->pageAuditRunStorage->save($run, $this->settings->ttlSeconds);
        }
    }

    public function cancel(PageAuditRun $run): void
    {
        $this->pageAuditCrawler->cancel($run);
    }

    public function delete(PageAuditRun $run): void
    {
        $ttl = $this->settings->ttlSeconds;
        $isActive = $run->status->isActive();

        if ($isActive) {
            $this->pageAuditCrawler->cancel($run);
        }

        $this->pageAuditRunStorage->delete($run);
        $this->removeListedIds([$run->id]);

        if ($isActive) {
            return;
        }

        $this->pageAuditRunStorage->clearCancel($run->id);
        $this->pageAuditRunStorage->unregister($run->id, $ttl);

        $sandbox = $run->sandboxDatabase;
        if ($sandbox !== null) {
            $this->pageAuditRunStorage->releaseSandboxOwner($sandbox, $run->id);
        }
    }

    public function resetCache(): void
    {
        $maxPagesByRun = [];
        $listedIds = $this->pageAuditRunStorage->listIds();
        foreach ($listedIds as $runId) {
            $maxPagesByRun[$runId] = $this->settings->maxPages;
        }

        $entries = $this->pageAuditRunStorage->getRegistry();
        foreach ($entries as $entry) {
            $runId = $entry->runId;
            $maxPagesByRun[$runId] = $entry->maxPages;
        }

        $ttl = $this->settings->ttlSeconds;
        $expiresAt = time() + $ttl;
        $stoppingEntries = [];
        $stoppingRuns = [];
        foreach ($maxPagesByRun as $runId => $maxPages) {
            $runId = (string) $runId;
            $isRunning = $this->isLeftoverRunning($runId);
            if (!$isRunning) {
                $this->pageAuditRunStorage->deleteLeftover($runId, $maxPages);

                continue;
            }

            $this->pageAuditRunStorage->requestCancel($runId, $ttl);
            $run = $this->pageAuditRunStorage->get($runId);
            if ($run !== null) {
                $this->pageAuditRunStorage->delete($run);
            }

            $stoppingEntries[] = new PageAuditCacheEntry($runId, $maxPages, $expiresAt);
            $stoppingRuns[$runId] = true;
        }

        $databases = $this->pageAuditDatabaseRegistry->all();
        foreach ($databases as $database) {
            $sandbox = $database->sandboxName;
            $ownerId = $this->pageAuditRunStorage->getSandboxOwner($sandbox);
            $isStoppingOwner = $ownerId !== null && isset($stoppingRuns[$ownerId]);

            if (!$isStoppingOwner) {
                $this->pageAuditRunStorage->deleteSandboxOwner($sandbox);
            }
        }

        $this->pageAuditRunStorage->deleteIndex();

        if ($stoppingEntries !== []) {
            $this->pageAuditRunStorage->saveRegistry($stoppingEntries, $ttl);
        }
    }

    public function cleanupCache(): PageAuditCacheCleanup
    {
        $ttl = $this->settings->ttlSeconds;
        $now = time();
        $refreshBefore = $now + intdiv($ttl, 2);
        $storedIds = $this->pageAuditRunStorage->listIds();
        $listedIds = [];
        $deadIds = [];
        $finishedCount = 0;
        foreach ($storedIds as $runId) {
            $run = $this->getRun($runId);
            if ($run === null) {
                $deadIds[] = $runId;

                continue;
            }

            $listedIds[] = $runId;
            $isActive = $run->status->isActive();
            $finishedCount += $isActive ? 0 : 1;
        }

        if ($deadIds !== []) {
            $this->removeListedIds($deadIds);
        }

        $listedRuns = array_fill_keys($listedIds, true);
        $entries = $this->pageAuditRunStorage->getRegistry();
        $registeredIds = array_column($entries, 'runId');
        $registeredRuns = array_fill_keys($registeredIds, true);
        foreach ($deadIds as $runId) {
            $isRegistered = isset($registeredRuns[$runId]);
            if (!$isRegistered) {
                $entries[] = new PageAuditCacheEntry($runId, $this->settings->maxPages, $now + $ttl);
            }
        }

        $keptEntries = [];
        $knownRuns = [];
        $cleanedCount = 0;
        $waitingCount = 0;
        $isChanged = false;

        foreach ($entries as $entry) {
            $runId = $entry->runId;
            $knownRuns[$runId] = true;
            $isListed = isset($listedRuns[$runId]);
            if ($isListed) {
                $isOld = $entry->expiresAt < $refreshBefore;
                $expiresAt = $now + $ttl;
                $keptEntries[] = $isOld ? new PageAuditCacheEntry($runId, $entry->maxPages, $expiresAt) : $entry;
                $isChanged = $isChanged || $isOld;

                continue;
            }

            $isRunning = $this->isLeftoverRunning($runId);
            if ($isRunning) {
                $keptEntries[] = $entry;
                $waitingCount++;

                continue;
            }

            $this->pageAuditRunStorage->deleteLeftover($runId, $entry->maxPages);
            $cleanedCount++;
            $isChanged = true;
        }

        foreach ($listedIds as $runId) {
            $isKnown = isset($knownRuns[$runId]);
            if (!$isKnown) {
                $expiresAt = $now + $ttl;
                $keptEntries[] = new PageAuditCacheEntry($runId, $this->settings->maxPages, $expiresAt);
                $isChanged = true;
            }
        }

        if ($isChanged) {
            $this->pageAuditRunStorage->saveRegistry($keptEntries, $ttl);
        }

        $reportCount = count($listedIds);

        return new PageAuditCacheCleanup(
            reportCount: $reportCount,
            finishedCount: $finishedCount,
            cleanedCount: $cleanedCount,
            waitingCount: $waitingCount
        );
    }

    /**
     * @return list<string>
     */
    public function clearFinished(): array
    {
        $deletedIds = [];
        $runs = $this->listRuns();
        foreach ($runs as $run) {
            $isActive = $run->status->isActive();
            if (!$isActive) {
                $this->delete($run);
                $deletedIds[] = $run->id;
            }
        }

        return $deletedIds;
    }

    /**
     * @param list<string> $runIds
     * @return list<string>
     */
    public function deleteRuns(array $runIds): array
    {
        $deletedIds = [];
        foreach ($runIds as $runId) {
            $run = $this->getRun($runId);
            if ($run !== null) {
                $this->delete($run);
                $deletedIds[] = $run->id;
            }
        }

        return $deletedIds;
    }

    private function findingsFingerprint(PageAuditRun $run): string
    {
        $updatedAt = $run->updatedAt ?? $run->createdAt;
        $settings = [$this->settings->thresholds, $this->settings->heuristics->readWriteIgnoreTablePattern];
        $serializedSettings = serialize($settings);
        $settingsHash = hash('xxh128', $serializedSettings);
        $pageCount = count($run->pages);
        $codeVersion = $this->findingsCodeVersion();

        return $updatedAt->format('U.u') . '|' . $pageCount . '|' . $settingsHash . '|' . $codeVersion;
    }

    private function findingsCodeVersion(): string
    {
        $versions = [];
        foreach (self::FINDINGS_CODE_CLASSES as $className) {
            $reflection = new ReflectionClass($className);
            $fileName = $reflection->getFileName();
            $modifiedAt = $fileName === false ? false : filemtime($fileName);
            $versions[] = $modifiedAt === false ? '' : (string) $modifiedAt;
        }

        return implode('.', $versions);
    }

    private function isLeftoverRunning(string $runId): bool
    {
        $hasLease = $this->pageAuditRunStorage->hasLease($runId);
        if ($hasLease) {
            return true;
        }

        $run = $this->pageAuditRunStorage->get($runId);

        if ($run === null) {
            return false;
        }

        $isRunning = $run->status === PageAuditRunStatus::RUNNING;
        $lastUpdate = $run->updatedAt ?? $run->createdAt;
        $idleSeconds = time() - $lastUpdate->getTimestamp();

        return $isRunning && $idleSeconds < $this->settings->stalledSeconds;
    }

    /**
     * @param list<string> $removedIds
     */
    private function removeListedIds(array $removedIds): void
    {
        $removedRuns = array_fill_keys($removedIds, true);
        $currentIds = $this->pageAuditRunStorage->listIds();
        $keptIds = array_filter($currentIds, static fn (string $id): bool => !isset($removedRuns[$id]));
        $keptIds = array_values($keptIds);
        $this->pageAuditRunStorage->saveIds($keptIds, $this->settings->ttlSeconds);
    }
}
