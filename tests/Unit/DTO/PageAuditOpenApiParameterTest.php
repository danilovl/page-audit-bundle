<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditOpenApiParameter;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditOpenApiParameterTest extends TestCase
{
    public function testFromArrayReadsFields(): void
    {
        $parameterData = [
            'name' => 'currency',
            'in' => 'query',
            'required' => true,
            'schema' => [
                'type' => 'string',
                'format' => 'iso',
                'enum' => [
                    'CZK',
                    5,
                    null,
                    ['x'],
                    true
                ]
            ]
        ];
        $parameter = PageAuditOpenApiParameter::fromArray($parameterData);

        $this->assertSame('currency', $parameter->name);
        $this->assertSame('query', $parameter->in);
        $this->assertTrue($parameter->isRequired);
        $this->assertNull($parameter->example);
        $this->assertSame(['CZK', '5', '1'], $parameter->enum);
        $this->assertSame('string', $parameter->type);
        $this->assertSame('iso', $parameter->format);
    }

    public function testFromArrayWithInvalidValues(): void
    {
        $parameterData = [
            'name' => 5,
            'required' => 'yes',
            'schema' => 'string'
        ];
        $parameter = PageAuditOpenApiParameter::fromArray($parameterData);

        $this->assertSame('', $parameter->name);
        $this->assertSame('', $parameter->in);
        $this->assertFalse($parameter->isRequired);
        $this->assertSame([], $parameter->enum);
        $this->assertSame('', $parameter->type);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideExampleCases')]
    public function testExample(array $data, ?string $expected): void
    {
        $parameter = PageAuditOpenApiParameter::fromArray($data);

        $this->assertSame($expected, $parameter->example);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideValueCases')]
    public function testValue(array $data, ?string $expected): void
    {
        $parameter = PageAuditOpenApiParameter::fromArray($data);

        $this->assertSame($expected, $parameter->value());
    }

    public static function provideExampleCases(): Generator
    {
        yield 'parameter example' => [
            [
                'example' => 'a',
                'schema' => ['example' => 'b', 'default' => 'c']
            ],
            'a'
        ];
        yield 'schema example' => [
            [
                'schema' => ['example' => 'b', 'default' => 'c']
            ],
            'b'
        ];
        yield 'schema default' => [
            [
                'schema' => ['default' => 'c']
            ],
            'c'
        ];
        yield 'integer' => [
            ['example' => 10],
            '10'
        ];
        yield 'float' => [
            ['example' => 1.5],
            '1.5'
        ];
        yield 'true' => [
            ['example' => true],
            '1'
        ];
        yield 'false' => [
            ['example' => false],
            '0'
        ];
        yield 'array' => [
            [
                'example' => ['a']
            ],
            null
        ];
        yield 'missing' => [
            [],
            null
        ];
    }

    public static function provideValueCases(): Generator
    {
        yield 'example first' => [
            [
                'example' => '2024-01',
                'schema' => [
                    'enum' => ['a', 'b']
                ]
            ],
            '2024-01'
        ];
        yield 'first enum' => [
            [
                'schema' => [
                    'enum' => ['a', 'b']
                ]
            ],
            'a'
        ];
        yield 'nothing' => [
            [],
            null
        ];
    }
}
