<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditRunListItem
{
    public function __construct(
        public PageAuditRun $run,
        public PageAuditSummary $summary
    ) {}
}
