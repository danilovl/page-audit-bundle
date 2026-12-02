<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\PageAuditServerMetrics;
use Psr\Cache\CacheItemPoolInterface;
use Throwable;

readonly class PageAuditMetricsStorage
{
    public function __construct(private CacheItemPoolInterface $cachePool) {}

    public function save(string $requestId, PageAuditServerMetrics $metrics): void
    {
        $key = PageAuditConstant::CACHE_METRICS_PREFIX . $requestId;

        try {
            $item = $this->cachePool->getItem($key);
            $item->set($metrics);
            $item->expiresAfter(PageAuditConstant::METRICS_TTL);
            $this->cachePool->save($item);
        } catch (Throwable) {
        }
    }

    public function pull(string $requestId): ?PageAuditServerMetrics
    {
        $key = PageAuditConstant::CACHE_METRICS_PREFIX . $requestId;

        try {
            $item = $this->cachePool->getItem($key);
            $data = $item->get();
            $this->cachePool->deleteItem($key);
        } catch (Throwable) {
            return null;
        }

        $isMatch = $item->isHit() && $data instanceof PageAuditServerMetrics;

        return $isMatch ? $data : null;
    }
}
