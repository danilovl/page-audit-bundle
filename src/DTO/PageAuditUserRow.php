<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditUserRow
{
    private const array DISABLED_VALUES = ['0', '', 'false'];

    public function __construct(
        public string $id,
        public string $identifier,
        public ?string $roles = null,
        public ?string $enabled = null
    ) {}

    public function isEnabled(): bool
    {
        return $this->enabled === null || !in_array($this->enabled, self::DISABLED_VALUES, true);
    }
}
