<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use BackedEnum;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditClassAliases,
    PageAuditInputFields,
    PageAuditRequestInputs
};
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\HttpKernel\Attribute\{
    MapQueryParameter,
    MapQueryString,
    MapRequestPayload
};

class PageAuditRequestInputScanner
{
    private const string GETTER = '(get|getString|getInt|getBoolean|getAlpha|getAlnum|getDigits|getEnum|filter|has)';

    private const string ARGUMENTS = '\(\s*[\'"]([A-Za-z0-9_\-\[\]]+)[\'"]\s*(?:,\s*([A-Za-z0-9_\\\\]+)::class)?';

    private const string QUERY_PATTERN = '~->query->' . self::GETTER . self::ARGUMENTS . '~';

    private const string REQUEST_PATTERN = '~->request->' . self::GETTER . self::ARGUMENTS . '~';

    private const string PAYLOAD_PATTERN = '~->getPayload\(\)->' . self::GETTER . self::ARGUMENTS . '~';

    private const string JSON_PATTERN = '~->toArray\(\)|json_decode\(\s*\$request->getContent\(\)~';

    private const string USE_PATTERN = '~^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?;~m';

    private const string GROUP_USE_PATTERN = '~^use\s+([A-Za-z0-9_\\\\]+)\\\\\{([^}]*)\};~m';

    private const string GROUP_ITEM_PATTERN = '~^\s*([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?\s*$~';

    private const array GETTER_TYPES = [
        'getInt' => PageAuditRequestInputs::TYPE_INT,
        'getDigits' => PageAuditRequestInputs::TYPE_INT,
        'getBoolean' => PageAuditRequestInputs::TYPE_BOOL
    ];

    private const array PHP_TYPES = [
        'int' => PageAuditRequestInputs::TYPE_INT,
        'float' => PageAuditRequestInputs::TYPE_FLOAT,
        'bool' => PageAuditRequestInputs::TYPE_BOOL
    ];

    /**
     * @var array<string, PageAuditRequestInputs>
     */
    private array $inputs = [];

    /**
     * @var array<string, string>
     */
    private array $types = [];

    /**
     * @var list<string>
     */
    private array $nullable = [];

    public function __construct(private readonly PageAuditControllerReflector $pageAuditControllerReflector) {}

    public function scan(string $routeName): PageAuditRequestInputs
    {
        if (isset($this->inputs[$routeName])) {
            return $this->inputs[$routeName];
        }

        $this->types = [];
        $this->nullable = [];
        $query = new PageAuditInputFields;
        $body = new PageAuditInputFields;
        $requiredQuery = [];
        $isJsonBody = false;
        $parameters = $this->pageAuditControllerReflector->parameters($routeName);
        foreach ($parameters as $parameter) {
            $queryParameter = $this->queryParameter($parameter);
            if ($queryParameter !== null) {
                $query = $query->merge($queryParameter);
                $isRequired = !$parameter->isDefaultValueAvailable() && !$parameter->allowsNull();
                $parameterNames = array_keys($queryParameter->fields);
                $requiredQuery = $isRequired ? [...$requiredQuery, ...$parameterNames] : $requiredQuery;
            }

            $queryString = $this->mappedObject($parameter, MapQueryString::class);
            $query = $query->merge($queryString);
            $payload = $this->mappedObject($parameter, MapRequestPayload::class);
            if (!$payload->isEmpty()) {
                $body = $body->merge($payload);
                $isJsonBody = true;
            }
        }

        $source = $this->pageAuditControllerReflector->source($routeName);
        $uses = $this->uses($source);
        $sourceQuery = $this->scanSource($source, self::QUERY_PATTERN, $uses);
        $sourceRequest = $this->scanSource($source, self::REQUEST_PATTERN, $uses);
        $sourcePayload = $this->scanSource($source, self::PAYLOAD_PATTERN, $uses);
        $query = $sourceQuery->merge($query);
        $body = $sourceRequest->merge($sourcePayload)->merge($body);
        $hasJson = preg_match(self::JSON_PATTERN, $source) === 1;
        $isJsonBody = $isJsonBody || !$sourcePayload->isEmpty() || ($hasJson && $body->isEmpty());

        $this->inputs[$routeName] = new PageAuditRequestInputs(
            query: $query,
            body: $body,
            isJsonBody: $isJsonBody,
            types: $this->types,
            requiredQuery: $requiredQuery,
            nullable: $this->nullable
        );

        return $this->inputs[$routeName];
    }

    private function queryParameter(ReflectionParameter $parameter): ?PageAuditInputFields
    {
        $attributes = $parameter->getAttributes(MapQueryParameter::class);
        if ($attributes === []) {
            return null;
        }

        $attribute = $attributes[0]->newInstance();
        $name = $attribute->name ?? $parameter->getName();
        $type = $parameter->getType();
        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : '';
        $this->addType($name, $typeName);
        $candidates = $this->enumValues($typeName);
        $fields = new PageAuditInputFields;

        return $fields->with($name, $candidates);
    }

    /**
     * @param class-string $attributeClass
     */
    private function mappedObject(ReflectionParameter $parameter, string $attributeClass): PageAuditInputFields
    {
        $fields = new PageAuditInputFields;
        $attributes = $parameter->getAttributes($attributeClass);
        $type = $parameter->getType();

        if ($attributes === [] || !$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return $fields;
        }

        $class = $type->getName();
        if (!class_exists($class)) {
            return $fields;
        }

        $reflectionClass = new ReflectionClass($class);
        $properties = $reflectionClass->getProperties(ReflectionProperty::IS_PUBLIC);
        foreach ($properties as $property) {
            $name = $property->getName();
            $propertyType = $property->getType();
            $typeName = $propertyType instanceof ReflectionNamedType ? $propertyType->getName() : '';
            $this->addType($name, $typeName);
            $isNullable = $propertyType === null || $propertyType->allowsNull();
            if ($isNullable) {
                $this->nullable[] = $name;
            }

            $candidates = $this->enumValues($typeName);
            $fields = $fields->with($name, $candidates);
        }

        return $fields;
    }

    private function scanSource(
        string $source,
        string $pattern,
        PageAuditClassAliases $uses
    ): PageAuditInputFields {
        $fields = new PageAuditInputFields;

        if ($source === '') {
            return $fields;
        }

        preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $getter = $match[1];
            $name = $match[2];
            $shortClass = $match[3] ?? '';
            $class = $uses->resolve($shortClass);
            $candidates = $class === '' ? [] : $this->enumValues($class);
            $existing = $fields->candidates($name);
            $fields = $fields->with($name, $existing === [] ? $candidates : $existing);
            $getterType = self::GETTER_TYPES[$getter] ?? null;
            if ($getterType !== null) {
                $this->types[$name] ??= $getterType;
            }
        }

        return $fields;
    }

    private function addType(string $name, string $typeName): void
    {
        $type = self::PHP_TYPES[$typeName] ?? null;
        if ($type !== null) {
            $this->types[$name] = $type;
        }
    }

    private function uses(string $source): PageAuditClassAliases
    {
        preg_match_all(self::USE_PATTERN, $source, $matches, PREG_SET_ORDER);
        $uses = new PageAuditClassAliases;
        foreach ($matches as $match) {
            $class = $match[1];
            $segments = explode('\\', $class);
            $shortName = end($segments);
            $alias = $match[2] ?? '';
            $alias = $alias === '' ? $shortName : $alias;
            $uses->add($alias, $class);
        }

        preg_match_all(self::GROUP_USE_PATTERN, $source, $groupMatches, PREG_SET_ORDER);
        foreach ($groupMatches as $groupMatch) {
            $prefix = $groupMatch[1];
            $items = explode(',', $groupMatch[2]);
            foreach ($items as $item) {
                $isItem = preg_match(self::GROUP_ITEM_PATTERN, $item, $itemMatch) === 1;
                if (!$isItem) {
                    continue;
                }

                $class = $prefix . '\\' . $itemMatch[1];
                $segments = explode('\\', $itemMatch[1]);
                $shortName = end($segments);
                $alias = $itemMatch[2] ?? '';
                $alias = $alias === '' ? $shortName : $alias;
                $uses->add($alias, $class);
            }
        }

        return $uses;
    }

    /**
     * @return list<string>
     */
    private function enumValues(string $class): array
    {
        $isEnum = $class !== '' && enum_exists($class) && is_subclass_of($class, BackedEnum::class);
        if (!$isEnum) {
            return [];
        }

        $values = [];
        $reflectionEnum = new ReflectionEnum($class);
        $cases = $reflectionEnum->getCases();
        foreach ($cases as $case) {
            $value = $case->getValue();
            if ($value instanceof BackedEnum) {
                $values[] = (string) $value->value;
            }
        }

        return $values;
    }
}
