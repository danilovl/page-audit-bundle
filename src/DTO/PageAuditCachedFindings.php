<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditCachedFindings
{
    /**
     * @param list<PageAuditFinding> $findings
     */
    public function __construct(public string $fingerprint, public array $findings) {}
}
