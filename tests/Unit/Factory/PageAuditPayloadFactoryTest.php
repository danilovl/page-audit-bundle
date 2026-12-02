<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditOpenApi,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Danilovl\PageAuditBundle\Factory\PageAuditPayloadFactory;
use Danilovl\PageAuditBundle\Service\{
    PageAuditParameterResolver,
    PageAuditValueGuesser
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditSettingsTrait;
use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\TestCase;

class PageAuditPayloadFactoryTest extends TestCase
{
    use PageAuditSettingsTrait;

    private PageAuditPayloadFactory $factory;

    private PageAuditRun $run;

    protected function setUp(): void
    {
        $settings = $this->createSettings();
        $parameterResolver = $this->createStub(PageAuditParameterResolver::class);
        $parameterResolver->method('idForName')->willReturnCallback($this->idForName(...));
        $valueGuesser = new PageAuditValueGuesser($settings, $parameterResolver, 'cs');
        $this->factory = new PageAuditPayloadFactory($parameterResolver, $valueGuesser);

        $createdAt = new DateTimeImmutable;
        $this->run = new PageAuditRun(
            id: 'run-1',
            status: PageAuditRunStatus::RUNNING,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 10,
            createdAt: $createdAt
        );
    }

    public function testScalarValues(): void
    {
        $payload = $this->createPayload();

        $this->assertSame('Page audit', $payload['name']);
        $this->assertSame(1, $payload['categoryId']);
        $this->assertSame(3, $payload['quantity']);
        $this->assertSame(1, $payload['page']);
        $this->assertSame(5, $payload['price']);
        $this->assertSame(1, $payload['rate']);
        $this->assertFalse($payload['active']);
        $this->assertSame('draft', $payload['status']);
        $this->assertSame('X1', $payload['code']);
        $this->assertSame('cs', $payload['locale']);
    }

    public function testStringFormats(): void
    {
        $payload = $this->createPayload();

        $today = new DateTimeImmutable;
        $expectedDate = $today->format('Y-m-d');
        $expectedMonth = $today->format('Y-m');
        $expectedDateTime = $today->format(DateTimeInterface::ATOM);
        $this->assertSame($expectedDate, $payload['birthDate']);
        $this->assertSame($expectedDate, $payload['startDate']);
        $this->assertSame($expectedMonth, $payload['reportMonth']);
        $this->assertSame('page-audit@example.com', $payload['contact']);
        $this->assertIsString($payload['createdAt']);
        $this->assertSame(mb_strlen($expectedDateTime), mb_strlen($payload['createdAt']));
    }

    public function testArrayValues(): void
    {
        $payload = $this->createPayload();

        $this->assertSame(['Page audit'], $payload['tags']);
        $expectedLines = [
            ['productId' => 42, 'amount' => 10]
        ];
        $this->assertSame($expectedLines, $payload['lines']);
        $this->assertSame([], $payload['extra']);
    }

    public function testUnknownOperationGivesObject(): void
    {
        $openApi = $this->createOpenApi();

        $json = $this->factory->createJson($this->run, $openApi, '/api/unknown', 'post');

        $this->assertSame('{}', $json);
    }

    public function testRecursionStopsAtDepth(): void
    {
        $openApi = $this->createOpenApi();

        $json = $this->factory->createJson($this->run, $openApi, '/api/nodes', 'post');

        $expected = str_repeat('{"child":', 7) . 'null' . str_repeat('}', 7);
        $this->assertSame($expected, $json);
    }

    public function testUnicodeAndSlashesKept(): void
    {
        $openApi = $this->createOpenApi();

        $json = $this->factory->createJson($this->run, $openApi, '/api/links', 'post');

        $this->assertSame('{"url":"https://example.com/č"}', $json);
    }

    private function idForName(PageAuditRun $run, string $name): ?string
    {
        return $name === 'productId' ? '42' : null;
    }

    /**
     * @return array<mixed>
     */
    private function createPayload(): array
    {
        $openApi = $this->createOpenApi();
        $json = $this->factory->createJson($this->run, $openApi, '/api/products', 'post');
        $payload = json_decode($json, true);

        $this->assertIsArray($payload);

        return $payload;
    }

    private function createOpenApi(): PageAuditOpenApi
    {
        $data = [
            'paths' => [
                '/api/products' => [
                    'post' => $this->requestBody('Product')
                ],
                '/api/nodes' => [
                    'post' => $this->requestBody('Node')
                ],
                '/api/links' => [
                    'post' => $this->requestBody('Link')
                ]
            ],
            'components' => [
                'schemas' => [
                    'Product' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'categoryId' => ['type' => 'integer'],
                            'quantity' => [
                                'type' => 'integer',
                                'minimum' => 3
                            ],
                            'page' => [
                                'type' => 'integer',
                                'minimum' => -5
                            ],
                            'price' => [
                                'type' => 'number',
                                'minimum' => 5
                            ],
                            'rate' => ['type' => 'number'],
                            'active' => ['type' => 'boolean'],
                            'status' => [
                                'type' => 'string',
                                'enum' => ['draft', 'published']
                            ],
                            'code' => [
                                'type' => 'string',
                                'example' => 'X1'
                            ],
                            'locale' => ['type' => 'string'],
                            'birthDate' => [
                                'type' => 'string',
                                'format' => 'date'
                            ],
                            'startDate' => ['type' => 'string'],
                            'reportMonth' => ['type' => 'string'],
                            'contact' => [
                                'type' => 'string',
                                'format' => 'email'
                            ],
                            'createdAt' => [
                                'type' => 'string',
                                'format' => 'date-time'
                            ],
                            'tags' => [
                                'type' => 'array',
                                'items' => ['type' => 'string']
                            ],
                            'lines' => [
                                'type' => 'array',
                                'items' => ['$ref' => '#/components/schemas/Line']
                            ],
                            'extra' => [
                                'type' => 'array',
                                'items' => ['type' => 'object']
                            ],
                            'broken' => 'not a schema'
                        ]
                    ],
                    'Line' => [
                        'type' => 'object',
                        'properties' => [
                            'productId' => ['type' => 'integer'],
                            'amount' => [
                                'type' => 'integer',
                                'example' => 10
                            ]
                        ]
                    ],
                    'Node' => [
                        'type' => 'object',
                        'properties' => [
                            'child' => ['$ref' => '#/components/schemas/Node']
                        ]
                    ],
                    'Link' => [
                        'type' => 'object',
                        'properties' => [
                            'url' => [
                                'type' => 'string',
                                'example' => 'https://example.com/č'
                            ]
                        ]
                    ]
                ]
            ]
        ];

        return PageAuditOpenApi::fromArray($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestBody(string $schemaName): array
    {
        $ref = '#/components/schemas/' . $schemaName;

        return [
            'requestBody' => [
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => $ref]
                    ]
                ]
            ]
        ];
    }
}
