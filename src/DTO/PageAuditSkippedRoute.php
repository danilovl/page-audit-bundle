<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\PageAuditSkipReason;

readonly class PageAuditSkippedRoute
{
    public function __construct(
        public string $route,
        public string $path,
        public PageAuditSkipReason $reason,
        public string $detail = '',
        public string $method = PageAuditQueueItem::METHOD_GET
    ) {}

    public function isRead(): bool
    {
        return $this->method === PageAuditQueueItem::METHOD_GET;
    }
}
