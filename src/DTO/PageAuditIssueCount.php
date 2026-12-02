<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\PageAuditIssueType;

class PageAuditIssueCount
{
    public int $warningCount = 0;

    public int $criticalCount = 0;

    public function __construct(public PageAuditIssueType $type) {}

    public function add(PageAuditIssue $issue): void
    {
        if ($issue->grade->weight() >= 2) {
            $this->criticalCount++;
        } else {
            $this->warningCount++;
        }
    }

    public function getTotal(): int
    {
        return $this->warningCount + $this->criticalCount;
    }
}
