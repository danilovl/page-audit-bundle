<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditDatabaseChoice
{
    public function __construct(
        public ?string $copyKey = null,
        public ?string $existingReference = null
    ) {}
}
