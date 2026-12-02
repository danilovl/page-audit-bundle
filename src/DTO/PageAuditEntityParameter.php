<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditEntityParameter
{
    /**
     * @param class-string $class
     */
    public function __construct(
        public string $variable,
        public string $class,
        public string $field
    ) {}
}
