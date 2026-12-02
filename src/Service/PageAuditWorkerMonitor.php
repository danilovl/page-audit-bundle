<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

class PageAuditWorkerMonitor
{
    private const int HEARTBEAT_SECONDS = 10;

    private const int ALIVE_SECONDS = 90;

    /**
     * @var array<string, int>
     */
    private array $lastBeats = [];

    public function __construct(
        #[Autowire(service: 'page_audit.cache')]
        private readonly CacheItemPoolInterface $cachePool
    ) {}

    public function beat(string $transport): void
    {
        $now = time();
        $lastBeat = $this->lastBeats[$transport] ?? 0;

        if ($now - $lastBeat < self::HEARTBEAT_SECONDS) {
            return;
        }

        $this->lastBeats[$transport] = $now;
        $key = $this->key($transport);

        try {
            $item = $this->cachePool->getItem($key);
            $item->set($now);
            $item->expiresAfter(self::ALIVE_SECONDS * 2);
            $this->cachePool->save($item);
        } catch (Throwable) {
        }
    }

    public function lastSeen(string $transport): ?int
    {
        $key = $this->key($transport);

        try {
            $item = $this->cachePool->getItem($key);
        } catch (Throwable) {
            return null;
        }

        $value = $item->isHit() ? $item->get() : null;

        return is_int($value) ? $value : null;
    }

    public function isAlive(string $transport): bool
    {
        $lastSeen = $this->lastSeen($transport);

        return $lastSeen !== null && time() - $lastSeen <= self::ALIVE_SECONDS;
    }

    public function isCacheWritable(): bool
    {
        $value = bin2hex(random_bytes(8));

        try {
            $item = $this->cachePool->getItem(PageAuditConstant::CACHE_PROBE_KEY);
            $item->set($value);
            $item->expiresAfter(60);
            $this->cachePool->save($item);
            $readItem = $this->cachePool->getItem(PageAuditConstant::CACHE_PROBE_KEY);
        } catch (Throwable) {
            return false;
        }

        return $readItem->isHit() && $readItem->get() === $value;
    }

    private function key(string $transport): string
    {
        $safeTransport = preg_replace('~[^A-Za-z0-9_.]~', '_', $transport) ?? $transport;

        return PageAuditConstant::CACHE_WORKER_PREFIX . $safeTransport;
    }
}
