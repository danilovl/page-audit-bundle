<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\PageAuditSkipReason;

class PageAuditSkipReasonCount
{
    public int $count = 0;

    public function __construct(public PageAuditSkipReason $reason) {}
}
