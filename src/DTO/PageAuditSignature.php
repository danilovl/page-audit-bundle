<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditSignature
{
    public function __construct(
        public string $requestId,
        public ?string $databaseReference = null,
        public ?string $username = null,
        public PageAuditIsolationModes $isolation = new PageAuditIsolationModes
    ) {}
}
