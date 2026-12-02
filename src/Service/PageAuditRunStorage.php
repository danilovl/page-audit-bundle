<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditCacheEntry,
    PageAuditCachedFindings,
    PageAuditFinding,
    PageAuditPage,
    PageAuditRun,
    PageAuditServerMetrics
};
use DateTimeImmutable;
use Error;
use Psr\Cache\CacheItemPoolInterface;
use Throwable;

readonly class PageAuditRunStorage
{
    public function __construct(private CacheItemPoolInterface $cachePool) {}

    public function get(string $runId): ?PageAuditRun
    {
        $key = PageAuditConstant::CACHE_RUN_PREFIX . $runId;
        $data = $this->read($key);

        return $data instanceof PageAuditRun ? $data : null;
    }

    public function save(PageAuditRun $run, int $ttl): void
    {
        $key = PageAuditConstant::CACHE_RUN_PREFIX . $run->id;
        $run->updatedAt = new DateTimeImmutable;
        $run->updateProcessedCount();
        $this->write($key, $run, $ttl);
    }

    /**
     * @return list<string>
     */
    public function listIds(): array
    {
        $data = $this->read(PageAuditConstant::CACHE_RUN_LIST);
        $ids = is_array($data) ? $data : [];

        $stringIds = array_filter($ids, is_string(...));

        return array_values($stringIds);
    }

    /**
     * @param list<string> $ids
     */
    public function saveIds(array $ids, int $ttl): void
    {
        $this->write(PageAuditConstant::CACHE_RUN_LIST, $ids, $ttl);
    }

    public function delete(PageAuditRun $run): void
    {
        $pageIndexes = array_map(static fn (PageAuditPage $page): int => $page->index, $run->pages);
        $keys = $this->runKeys($run->id, $pageIndexes);

        $this->cachePool->deleteItems($keys);
    }

    public function deleteLeftover(string $runId, int $maxPages): void
    {
        $run = $this->get($runId);
        $pageIndexes = $maxPages > 0 ? range(0, $maxPages - 1) : [];

        if ($run !== null) {
            $runPageIndexes = array_map(static fn (PageAuditPage $page): int => $page->index, $run->pages);
            $pageIndexes = [...$pageIndexes, ...$runPageIndexes];
            $pageIndexes = array_unique($pageIndexes);
            $pageIndexes = array_values($pageIndexes);
        }

        $sandbox = $run?->sandboxDatabase;
        if ($sandbox !== null) {
            $this->releaseSandboxOwner($sandbox, $runId);
        }

        $keys = $this->runKeys($runId, $pageIndexes);
        $keys[] = PageAuditConstant::CACHE_CANCEL_PREFIX . $runId;
        $keys[] = PageAuditConstant::CACHE_LEASE_PREFIX . $runId;

        $this->cachePool->deleteItems($keys);
    }

    public function deleteIndex(): void
    {
        $keys = [PageAuditConstant::CACHE_RUN_LIST, PageAuditConstant::CACHE_REGISTRY];
        $this->cachePool->deleteItems($keys);
    }

    public function deleteSandboxOwner(string $sandbox): void
    {
        $key = $this->sandboxOwnerKey($sandbox);
        $this->cachePool->deleteItem($key);
    }

    public function hasLease(string $runId): bool
    {
        $key = PageAuditConstant::CACHE_LEASE_PREFIX . $runId;
        $owner = $this->read($key);

        return is_string($owner);
    }

    /**
     * @return list<PageAuditCacheEntry>
     */
    public function getRegistry(): array
    {
        $data = $this->read(PageAuditConstant::CACHE_REGISTRY);
        $items = is_array($data) ? $data : [];
        $entries = array_filter($items, static fn (mixed $item): bool => $item instanceof PageAuditCacheEntry);

        return array_values($entries);
    }

    /**
     * @param list<PageAuditCacheEntry> $entries
     */
    public function saveRegistry(array $entries, int $ttl): void
    {
        $this->write(PageAuditConstant::CACHE_REGISTRY, $entries, $ttl);
    }

    public function register(PageAuditRun $run, int $ttl): void
    {
        $entries = $this->getRegistry();
        foreach ($entries as $entry) {
            if ($entry->runId === $run->id) {
                return;
            }
        }

        $expiresAt = time() + $ttl;
        $entries[] = new PageAuditCacheEntry($run->id, $run->maxPages, $expiresAt);
        $this->saveRegistry($entries, $ttl);
    }

    public function unregister(string $runId, int $ttl): void
    {
        $entries = $this->getRegistry();
        $keptEntries = array_filter($entries, static fn (PageAuditCacheEntry $entry): bool => $entry->runId !== $runId);
        $isChanged = count($keptEntries) !== count($entries);

        if ($isChanged) {
            $this->saveRegistry(array_values($keptEntries), $ttl);
        }
    }

    /**
     * @param list<int> $pageIndexes
     * @return list<string>
     */
    private function runKeys(string $runId, array $pageIndexes): array
    {
        $keys = [
            PageAuditConstant::CACHE_RUN_PREFIX . $runId,
            PageAuditConstant::CACHE_OPENAPI_PREFIX . $runId,
            PageAuditConstant::CACHE_FINDINGS_PREFIX . $runId
        ];

        foreach (PageAuditConstant::CACHE_LEGACY_FINDINGS_PREFIXES as $prefix) {
            $keys[] = $prefix . $runId;
        }

        foreach ($pageIndexes as $pageIndex) {
            $keys[] = $this->pageKey($runId, $pageIndex);
        }

        return $keys;
    }

    /**
     * @return list<PageAuditFinding>|null
     */
    public function getFindings(string $runId, string $fingerprint): ?array
    {
        $key = PageAuditConstant::CACHE_FINDINGS_PREFIX . $runId;
        $data = $this->read($key);
        if (!$data instanceof PageAuditCachedFindings) {
            return null;
        }

        try {
            $isMatch = $data->fingerprint === $fingerprint;
            $findings = $data->findings;
        } catch (Error) {
            return null;
        }

        return $isMatch ? $findings : null;
    }

    /**
     * @param list<PageAuditFinding> $findings
     */
    public function saveFindings(
        string $runId,
        string $fingerprint,
        array $findings,
        int $ttl
    ): void {
        $key = PageAuditConstant::CACHE_FINDINGS_PREFIX . $runId;
        $cachedFindings = new PageAuditCachedFindings($fingerprint, $findings);
        $this->write($key, $cachedFindings, $ttl);
    }

    public function savePageMetrics(
        string $runId,
        int $index,
        PageAuditServerMetrics $metrics,
        int $ttl
    ): void {
        $key = $this->pageKey($runId, $index);
        $this->write($key, $metrics, $ttl);
    }

    public function getPageMetrics(string $runId, int $index): ?PageAuditServerMetrics
    {
        $key = $this->pageKey($runId, $index);
        $data = $this->read($key);

        return $data instanceof PageAuditServerMetrics ? $data : null;
    }

    /**
     * @return array<mixed>|null
     */
    public function getOpenApi(string $runId): ?array
    {
        $key = PageAuditConstant::CACHE_OPENAPI_PREFIX . $runId;
        $data = $this->read($key);

        return is_array($data) ? $data : null;
    }

    /**
     * @param array<mixed> $data
     */
    public function saveOpenApi(
        string $runId,
        array $data,
        int $ttl
    ): void {
        $key = PageAuditConstant::CACHE_OPENAPI_PREFIX . $runId;
        $this->write($key, $data, $ttl);
    }

    public function requestCancel(string $runId, int $ttl): void
    {
        $key = PageAuditConstant::CACHE_CANCEL_PREFIX . $runId;
        $this->write($key, true, $ttl);
    }

    public function isCancelRequested(string $runId): bool
    {
        $key = PageAuditConstant::CACHE_CANCEL_PREFIX . $runId;
        $item = $this->cachePool->getItem($key);

        return $item->isHit();
    }

    public function acquireLease(
        string $runId,
        string $token,
        int $ttl
    ): bool {
        $key = PageAuditConstant::CACHE_LEASE_PREFIX . $runId;
        $owner = $this->read($key);

        if (is_string($owner) && $owner !== $token) {
            return false;
        }

        $this->write($key, $token, $ttl);

        return true;
    }

    public function releaseLease(string $runId, string $token): void
    {
        $key = PageAuditConstant::CACHE_LEASE_PREFIX . $runId;
        $owner = $this->read($key);

        if ($owner === $token) {
            $this->cachePool->deleteItem($key);
        }
    }

    public function getSandboxOwner(string $sandbox): ?string
    {
        $key = $this->sandboxOwnerKey($sandbox);
        $owner = $this->read($key);

        return is_string($owner) ? $owner : null;
    }

    public function setSandboxOwner(
        string $sandbox,
        string $runId,
        int $ttl
    ): void {
        $key = $this->sandboxOwnerKey($sandbox);
        $this->write($key, $runId, $ttl);
    }

    public function releaseSandboxOwner(string $sandbox, string $runId): void
    {
        $owner = $this->getSandboxOwner($sandbox);

        if ($owner === $runId) {
            $key = $this->sandboxOwnerKey($sandbox);
            $this->cachePool->deleteItem($key);
        }
    }

    private function sandboxOwnerKey(string $sandbox): string
    {
        $hash = hash('xxh128', $sandbox);

        return PageAuditConstant::CACHE_SANDBOX_OWNER_PREFIX . $hash;
    }

    public function clearCancel(string $runId): void
    {
        $key = PageAuditConstant::CACHE_CANCEL_PREFIX . $runId;
        $this->cachePool->deleteItem($key);
    }

    private function pageKey(string $runId, int $index): string
    {
        return PageAuditConstant::CACHE_PAGE_PREFIX . $runId . '_' . $index;
    }

    private function read(string $key): mixed
    {
        try {
            $item = $this->cachePool->getItem($key);
        } catch (Throwable) {
            return null;
        }

        return $item->isHit() ? $item->get() : null;
    }

    private function write(
        string $key,
        mixed $data,
        int $ttl
    ): void {
        $item = $this->cachePool->getItem($key);
        $item->set($data);
        $item->expiresAfter($ttl);
        $this->cachePool->save($item);
    }
}
