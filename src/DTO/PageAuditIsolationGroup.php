<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditIsolationGroup
{
    /**
     * @param list<PageAuditIsolationComponent> $components
     */
    public function __construct(
        public string $key,
        public array $components
    ) {}

    public function getTitleKey(): string
    {
        return 'page_audit.isolation_group.' . $this->key;
    }

    public function getHelpKey(): string
    {
        return 'page_audit.isolation_group_help.' . $this->key;
    }
}
