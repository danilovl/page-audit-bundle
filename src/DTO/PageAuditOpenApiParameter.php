<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Helper\PageAuditArrayHelper;

readonly class PageAuditOpenApiParameter
{
    /**
     * @param list<string> $enum
     */
    public function __construct(
        public string $name,
        public string $in,
        public bool $isRequired,
        public ?string $example,
        public array $enum,
        public string $type,
        public string $format
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $schema = PageAuditArrayHelper::array($data, 'schema');
        $example = $data['example'] ?? $schema['example'] ?? $schema['default'] ?? null;
        $enumValues = PageAuditArrayHelper::array($schema, 'enum');
        $enum = [];
        foreach ($enumValues as $enumValue) {
            if (is_scalar($enumValue)) {
                $enum[] = (string) $enumValue;
            }
        }

        return new self(
            name: PageAuditArrayHelper::string($data, 'name'),
            in: PageAuditArrayHelper::string($data, 'in'),
            isRequired: PageAuditArrayHelper::bool($data, 'required'),
            example: is_scalar($example) ? self::scalarString($example) : null,
            enum: $enum,
            type: PageAuditArrayHelper::string($schema, 'type'),
            format: PageAuditArrayHelper::string($schema, 'format')
        );
    }

    public function value(): ?string
    {
        return $this->example ?? $this->enum[0] ?? null;
    }

    private static function scalarString(bool|float|int|string $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }
}
