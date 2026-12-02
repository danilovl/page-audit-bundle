<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditFormField
{
    /**
     * @param list<string> $options
     */
    public function __construct(
        public string $name,
        public string $value,
        public string $type,
        public bool $isRequired,
        public array $options = []
    ) {}
}
