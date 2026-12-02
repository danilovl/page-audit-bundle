<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;

readonly class PageAuditIsolationModes
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(public array $values = []) {}

    public function get(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    public function mode(PageAuditIsolationKey $key): string
    {
        $keyName = $key->value;
        $mode = $this->values[$keyName] ?? null;
        $isValid = $mode !== null && $key->isMode($mode);

        return $isValid ? $mode : $key->autoMode();
    }

    public function option(string $option): string
    {
        return $this->values[$option] ?? '';
    }

    public function with(string $name, string $value): self
    {
        $values = $this->values;
        $values[$name] = $value;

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
}
