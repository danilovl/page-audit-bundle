<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditIsolationChoice
{
    public function __construct(
        public ?string $mode = null,
        public ?string $profile = null,
        public PageAuditIsolationModes $overrides = new PageAuditIsolationModes
    ) {}
}
