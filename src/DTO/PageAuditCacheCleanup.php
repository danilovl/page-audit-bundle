<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditCacheCleanup
{
    public function __construct(
        public int $reportCount,
        public int $finishedCount,
        public int $cleanedCount,
        public int $waitingCount
    ) {}

    public function hasData(): bool
    {
        return $this->reportCount > 0 || $this->waitingCount > 0;
    }
}
