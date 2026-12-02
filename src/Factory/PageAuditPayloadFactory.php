<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditOpenApi,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditParameterResolver,
    PageAuditValueGuesser
};
use DateTimeImmutable;
use DateTimeInterface;
use stdClass;

readonly class PageAuditPayloadFactory
{
    private const int MAX_DEPTH = 6;

    public function __construct(
        private PageAuditParameterResolver $pageAuditParameterResolver,
        private PageAuditValueGuesser $pageAuditValueGuesser
    ) {}

    public function createJson(
        PageAuditRun $run,
        PageAuditOpenApi $openApi,
        string $path,
        string $method
    ): string {
        $schema = $openApi->requestSchema($path, $method);
        $payload = $this->sample($run, $openApi, $schema, '', 0);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? '{}' : $json;
    }

    /**
     * @param array<mixed> $schema
     */
    private function sample(
        PageAuditRun $run,
        PageAuditOpenApi $openApi,
        array $schema,
        string $name,
        int $depth
    ): mixed {
        $schema = $openApi->resolveRef($schema);

        if ($depth > self::MAX_DEPTH) {
            return null;
        }

        $hasExample = array_key_exists('example', $schema);
        if ($hasExample) {
            return $schema['example'];
        }

        $enum = is_array($schema['enum'] ?? null) ? $schema['enum'] : [];
        if ($enum !== []) {
            return $enum[0];
        }

        $type = is_string($schema['type'] ?? null) ? $schema['type'] : 'object';

        return match ($type) {
            'integer' => $this->integerValue($run, $schema, $name),
            'number' => $this->numberValue($schema),
            'boolean' => false,
            'string' => $this->stringValue($schema, $name),
            'array' => $this->arrayValue($run, $openApi, $schema, $name, $depth),
            default => $this->objectValue($run, $openApi, $schema, $depth)
        };
    }

    /**
     * @param array<mixed> $schema
     */
    private function integerValue(
        PageAuditRun $run,
        array $schema,
        string $name
    ): int {
        if ($name !== '') {
            $id = $this->pageAuditParameterResolver->idForName($run, $name);
            if ($id !== null) {
                return (int) $id;
            }
        }

        $minimum = $schema['minimum'] ?? null;

        return is_numeric($minimum) ? max((int) $minimum, 1) : 1;
    }

    /**
     * @param array<mixed> $schema
     */
    private function numberValue(array $schema): float
    {
        $minimum = $schema['minimum'] ?? null;

        return is_numeric($minimum) ? max((float) $minimum, 1.0) : 1.0;
    }

    /**
     * @param array<mixed> $schema
     */
    private function stringValue(array $schema, string $name): string
    {
        $today = new DateTimeImmutable;
        $format = is_string($schema['format'] ?? null) ? $schema['format'] : '';

        return match (true) {
            $format === 'date' => $today->format('Y-m-d'),
            $format === 'date-time' => $today->format(DateTimeInterface::ATOM),
            $format === 'email' => 'page-audit@example.com',
            preg_match('~month~i', $name) === 1 => $today->format('Y-m'),
            preg_match('~date~i', $name) === 1 => $today->format('Y-m-d'),
            default => $name === '' ? $this->pageAuditValueGuesser->defaultText() : $this->pageAuditValueGuesser->fallback($name)
        };
    }

    /**
     * @param array<mixed> $schema
     * @return list<mixed>
     */
    private function arrayValue(
        PageAuditRun $run,
        PageAuditOpenApi $openApi,
        array $schema,
        string $name,
        int $depth
    ): array {
        $items = is_array($schema['items'] ?? null) ? $schema['items'] : [];
        $items = $openApi->resolveRef($items);
        $hasProperties = is_array($items['properties'] ?? null) && $items['properties'] !== [];
        $isScalar = in_array($items['type'] ?? null, ['integer', 'number', 'string', 'boolean'], true);

        if (!$hasProperties && !$isScalar) {
            return [];
        }

        $itemValue = $this->sample($run, $openApi, $items, $name, $depth + 1);

        return [$itemValue];
    }

    /**
     * @param array<mixed> $schema
     */
    private function objectValue(
        PageAuditRun $run,
        PageAuditOpenApi $openApi,
        array $schema,
        int $depth
    ): stdClass {
        $object = new stdClass;
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach ($properties as $propertyName => $propertySchema) {
            if (!is_array($propertySchema)) {
                continue;
            }

            $propertyName = (string) $propertyName;
            $object->{$propertyName} = $this->sample($run, $openApi, $propertySchema, $propertyName, $depth + 1);
        }

        return $object;
    }
}
