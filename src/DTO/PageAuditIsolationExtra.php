<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditIsolationExtra
{
    public function __construct(
        public string $option,
        public string $mode,
        public string $placeholder = '',
        public bool $isTransportSelect = false
    ) {}

    public function getLabelKey(): string
    {
        return 'page_audit.isolation_extra.' . $this->option;
    }
}
