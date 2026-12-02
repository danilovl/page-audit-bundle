<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Helper\PageAuditArrayHelper;

readonly class PageAuditOpenApi
{
    private const string REF_PREFIX = '#/components/schemas/';

    private const string PARAMETER_REF_PREFIX = '#/components/parameters/';

    private const string JSON_CONTENT_TYPE = 'application/json';

    private const array HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /**
     * @param array<string, array<mixed>> $requestSchemas
     * @param array<string, array<mixed>> $schemas
     * @param array<string, list<PageAuditOpenApiParameter>> $parameters
     */
    public function __construct(
        public array $requestSchemas = [],
        public array $schemas = [],
        public array $parameters = []
    ) {}

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $components = PageAuditArrayHelper::array($data, 'components');
        $componentParameters = PageAuditArrayHelper::array($components, 'parameters');
        $requestSchemas = [];
        $parameters = [];
        $paths = PageAuditArrayHelper::array($data, 'paths');
        foreach ($paths as $path => $pathItem) {
            if (!is_array($pathItem)) {
                continue;
            }

            $pathParameterRows = PageAuditArrayHelper::array($pathItem, 'parameters');
            $pathParameters = self::createParameters($pathParameterRows, $componentParameters);
            foreach ($pathItem as $method => $operation) {
                $methodName = mb_strtolower((string) $method);
                $isMethod = in_array($methodName, self::HTTP_METHODS, true);

                if (!$isMethod || !is_array($operation)) {
                    continue;
                }

                $key = self::operationKey((string) $path, $methodName);
                $requestSchemas[$key] = self::operationSchema($operation);
                $operationParameterRows = PageAuditArrayHelper::array($operation, 'parameters');
                $operationParameters = self::createParameters($operationParameterRows, $componentParameters);
                $parameters[$key] = [...$pathParameters, ...$operationParameters];
            }
        }

        $schemas = [];
        $componentSchemas = PageAuditArrayHelper::array($components, 'schemas');
        foreach ($componentSchemas as $name => $schema) {
            if (is_array($schema)) {
                $schemaName = (string) $name;
                $schemas[$schemaName] = $schema;
            }
        }

        return new self(requestSchemas: $requestSchemas, schemas: $schemas, parameters: $parameters);
    }

    public function merge(self $other): self
    {
        return new self(
            requestSchemas: $this->requestSchemas + $other->requestSchemas,
            schemas: $this->schemas + $other->schemas,
            parameters: $this->parameters + $other->parameters
        );
    }

    public function hasOperation(string $path, string $method): bool
    {
        $key = self::operationKey($path, $method);

        return array_key_exists($key, $this->requestSchemas);
    }

    /**
     * @return array<mixed>
     */
    public function requestSchema(string $path, string $method): array
    {
        $key = self::operationKey($path, $method);

        return $this->requestSchemas[$key] ?? [];
    }

    /**
     * @return list<PageAuditOpenApiParameter>
     */
    public function queryParameters(string $path, string $method): array
    {
        $key = self::operationKey($path, $method);
        $parameters = $this->parameters[$key] ?? [];
        $queryParameters = array_filter($parameters, static fn (PageAuditOpenApiParameter $parameter): bool => $parameter->in === 'query');

        return array_values($queryParameters);
    }

    /**
     * @param array<mixed> $schema
     * @return array<mixed>
     */
    public function resolveRef(array $schema): array
    {
        $ref = $schema['$ref'] ?? null;
        $isComponentRef = is_string($ref) && str_starts_with($ref, self::REF_PREFIX);
        if (!$isComponentRef) {
            return $schema;
        }

        $schemaName = mb_substr($ref, mb_strlen(self::REF_PREFIX));

        return $this->schemas[$schemaName] ?? [];
    }

    /**
     * @param array<mixed> $rows
     * @param array<mixed> $componentParameters
     * @return list<PageAuditOpenApiParameter>
     */
    private static function createParameters(array $rows, array $componentParameters): array
    {
        $parameters = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $ref = $row['$ref'] ?? null;
            $isRef = is_string($ref) && str_starts_with($ref, self::PARAMETER_REF_PREFIX);
            if ($isRef) {
                $refName = mb_substr($ref, mb_strlen(self::PARAMETER_REF_PREFIX));
                $row = PageAuditArrayHelper::array($componentParameters, $refName);
            }

            $parameter = PageAuditOpenApiParameter::fromArray($row);
            if ($parameter->name !== '') {
                $parameters[] = $parameter;
            }
        }

        return $parameters;
    }

    private static function operationKey(string $path, string $method): string
    {
        $upperMethod = mb_strtoupper($method);

        return $upperMethod . ' ' . $path;
    }

    /**
     * @param array<mixed> $operation
     * @return array<mixed>
     */
    private static function operationSchema(array $operation): array
    {
        $requestBody = PageAuditArrayHelper::array($operation, 'requestBody');
        $content = PageAuditArrayHelper::array($requestBody, 'content');
        $jsonContent = PageAuditArrayHelper::array($content, self::JSON_CONTENT_TYPE);

        return PageAuditArrayHelper::array($jsonContent, 'schema');
    }
}
