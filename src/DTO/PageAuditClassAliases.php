<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

class PageAuditClassAliases
{
    /**
     * @var array<string, string>
     */
    private array $classes = [];

    public function add(string $alias, string $class): void
    {
        $this->classes[$alias] = $class;
    }

    public function resolve(string $alias): string
    {
        return $this->classes[$alias] ?? $alias;
    }
}
