<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditValues
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(public array $values = []) {}

    public function get(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }

    public function with(string $name, string $value): self
    {
        $values = $this->values;
        $values[$name] = $value;

        return new self($values);
    }

    public function without(string $name): self
    {
        $values = $this->values;
        unset($values[$name]);

        return new self($values);
    }

    public function merge(self $other): self
    {
        $values = [...$this->values, ...$other->values];

        return new self($values);
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    public function toQuery(): string
    {
        return http_build_query($this->values);
    }
}
