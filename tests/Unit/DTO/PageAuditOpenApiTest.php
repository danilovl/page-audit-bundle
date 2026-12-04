<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditOpenApi,
    PageAuditOpenApiParameter
};
use PHPUnit\Framework\TestCase;

class PageAuditOpenApiTest extends TestCase
{
    public function testFromArrayReadsOperations(): void
    {
        $openApi = $this->createOpenApi();

        $this->assertTrue($openApi->hasOperation('/api/products', 'GET'));
        $this->assertTrue($openApi->hasOperation('/api/products', 'post'));
        $this->assertFalse($openApi->hasOperation('/api/products', 'delete'));
        $this->assertFalse($openApi->hasOperation('/api/products', 'summary'));
        $this->assertFalse($openApi->hasOperation('/api/broken', 'get'));
    }

    public function testRequestSchemaIsJsonSchema(): void
    {
        $openApi = $this->createOpenApi();

        $this->assertSame(['$ref' => '#/components/schemas/Product'], $openApi->requestSchema('/api/products', 'post'));
        $this->assertSame([], $openApi->requestSchema('/api/products', 'get'));
        $this->assertSame([], $openApi->requestSchema('/api/missing', 'get'));
    }

    public function testQueryParametersAreFiltered(): void
    {
        $openApi = $this->createOpenApi();

        $parameters = $openApi->queryParameters('/api/products', 'get');
        $names = array_map(static fn (PageAuditOpenApiParameter $parameter): string => $parameter->name, $parameters);

        $this->assertSame(['locale', 'page', 'currency'], $names);
        $this->assertSame([], $openApi->queryParameters('/api/missing', 'get'));
    }

    public function testReferencedParameterIsResolved(): void
    {
        $openApi = $this->createOpenApi();

        $parameters = $openApi->queryParameters('/api/products', 'get');
        $currency = $parameters[2];

        $this->assertTrue($currency->isRequired);
        $this->assertSame('CZK', $currency->value());
    }

    public function testResolveRef(): void
    {
        $openApi = $this->createOpenApi();
        $plain = ['type' => 'string'];

        $resolved = $openApi->resolveRef(['$ref' => '#/components/schemas/Product']);
        $missing = $openApi->resolveRef(['$ref' => '#/components/schemas/Shop']);
        $external = $openApi->resolveRef(['$ref' => 'other.json#/Product']);

        $this->assertSame(['type' => 'object'], $resolved);
        $this->assertSame([], $missing);
        $this->assertSame(['$ref' => 'other.json#/Product'], $external);
        $this->assertSame($plain, $openApi->resolveRef($plain));
    }

    public function testMergeKeepsFirstOperation(): void
    {
        $first = new PageAuditOpenApi(
            requestSchemas: [
                'POST /a' => ['type' => 'object']
            ],
            schemas: [
                'A' => ['type' => 'object']
            ]
        );
        $second = new PageAuditOpenApi(
            requestSchemas: [
                'POST /a' => ['type' => 'array'],
                'POST /b' => ['type' => 'string']
            ],
            schemas: [
                'B' => ['type' => 'string']
            ]
        );

        $merged = $first->merge($second);

        $this->assertSame(['type' => 'object'], $merged->requestSchema('/a', 'post'));
        $this->assertSame(['type' => 'string'], $merged->requestSchema('/b', 'post'));
        $this->assertSame(['A', 'B'], array_keys($merged->schemas));
    }

    private function createOpenApi(): PageAuditOpenApi
    {
        $data = [
            'paths' => [
                '/api/products' => [
                    'summary' => 'Products',
                    'parameters' => [
                        ['name' => 'locale', 'in' => 'query'],
                        ['name' => 'X-Token', 'in' => 'header']
                    ],
                    'get' => [
                        'parameters' => [
                            ['name' => 'page', 'in' => 'query'],
                            ['name' => 'id', 'in' => 'path'],
                            ['$ref' => '#/components/parameters/Currency'],
                            ['in' => 'query'],
                            'invalid'
                        ]
                    ],
                    'POST' => [
                        'requestBody' => [
                            'content' => [
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/Product']
                                ]
                            ]
                        ]
                    ],
                    'delete' => 'invalid'
                ],
                '/api/broken' => 'invalid'
            ],
            'components' => [
                'schemas' => [
                    'Product' => ['type' => 'object'],
                    'Invalid' => 'string'
                ],
                'parameters' => [
                    'Currency' => [
                        'name' => 'currency',
                        'in' => 'query',
                        'required' => true,
                        'example' => 'CZK'
                    ]
                ]
            ]
        ];

        return PageAuditOpenApi::fromArray($data);
    }
}
