<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditUserReference
{
    public function __construct(
        public string $table,
        public string $column
    ) {}

    public function getKey(): string
    {
        return $this->table . '.' . $this->column;
    }
}
