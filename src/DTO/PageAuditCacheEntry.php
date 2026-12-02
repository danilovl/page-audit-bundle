<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditCacheEntry
{
    public function __construct(
        public string $runId,
        public int $maxPages,
        public int $expiresAt
    ) {}
}
