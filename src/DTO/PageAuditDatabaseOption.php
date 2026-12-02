<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditDatabaseOption
{
    public function __construct(
        public string $reference,
        public string $name,
        public ?string $error = null
    ) {}
}
