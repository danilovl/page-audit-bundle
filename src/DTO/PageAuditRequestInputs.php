<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditRequestInputs
{
    public const string TYPE_STRING = 'string';

    public const string TYPE_INT = 'int';

    public const string TYPE_FLOAT = 'float';

    public const string TYPE_BOOL = 'bool';

    /**
     * @param array<string, string> $types
     * @param list<string> $requiredQuery
     * @param list<string> $nullable
     */
    public function __construct(
        public PageAuditInputFields $query = new PageAuditInputFields,
        public PageAuditInputFields $body = new PageAuditInputFields,
        public bool $isJsonBody = false,
        public array $types = [],
        public array $requiredQuery = [],
        public array $nullable = []
    ) {}

    public function isNullable(string $name): bool
    {
        return in_array($name, $this->nullable, true);
    }

    public function isEmpty(): bool
    {
        return $this->query->isEmpty() && $this->body->isEmpty();
    }

    public function type(string $name): string
    {
        return $this->types[$name] ?? self::TYPE_STRING;
    }
}
