<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType
};

readonly class PageAuditIssue
{
    public function __construct(
        public PageAuditIssueType $type,
        public PageAuditGrade $grade,
        public string $value,
        public string $limit = ''
    ) {}
}
