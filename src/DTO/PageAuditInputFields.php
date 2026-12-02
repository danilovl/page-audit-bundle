<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditInputFields
{
    /**
     * @param array<string, list<string>> $fields
     */
    public function __construct(public array $fields = []) {}

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->fields);
    }

    /**
     * @return list<string>
     */
    public function candidates(string $name): array
    {
        return $this->fields[$name] ?? [];
    }

    /**
     * @param list<string> $candidates
     */
    public function with(string $name, array $candidates): self
    {
        $fields = $this->fields;
        $fields[$name] = $candidates;

        return new self($fields);
    }

    public function merge(self $other): self
    {
        $fields = [...$this->fields, ...$other->fields];

        return new self($fields);
    }

    public function isEmpty(): bool
    {
        return $this->fields === [];
    }
}
