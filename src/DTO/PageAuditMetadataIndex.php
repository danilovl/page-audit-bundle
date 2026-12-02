<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Doctrine\ORM\Mapping\ClassMetadata;

class PageAuditMetadataIndex
{
    /**
     * @var array<string, ClassMetadata<object>>
     */
    private array $items = [];

    /**
     * @param ClassMetadata<object> $metadata
     */
    public function add(string $name, ClassMetadata $metadata): void
    {
        $this->items[$name] ??= $metadata;
    }

    /**
     * @return ClassMetadata<object>|null
     */
    public function find(string $name): ?ClassMetadata
    {
        return $this->items[$name] ?? null;
    }

    /**
     * @return list<ClassMetadata<object>>
     */
    public function all(): array
    {
        return array_values($this->items);
    }
}
