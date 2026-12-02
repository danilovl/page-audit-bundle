<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditGuessResult
{
    /**
     * @param list<PageAuditQueueItem> $items
     * @param list<PageAuditSkippedRoute> $skippedRoutes
     */
    public function __construct(
        public array $items,
        public array $skippedRoutes
    ) {}
}
