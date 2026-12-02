<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\Helper\PageAuditArrayHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditArrayHelperTest extends TestCase
{
    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideStringReadsOnlyStringsCases')]
    public function testStringReadsOnlyStrings(array $data, string $expected): void
    {
        $value = PageAuditArrayHelper::string($data, 'key', 'default');

        $this->assertSame($expected, $value);
    }

    public function testStringDefaultIsEmpty(): void
    {
        $value = PageAuditArrayHelper::string([], 'key');

        $this->assertSame('', $value);
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideBoolIsStrictTrueCases')]
    public function testBoolIsStrictTrue(array $data, bool $expected): void
    {
        $value = PageAuditArrayHelper::bool($data, 'key');

        $this->assertSame($expected, $value);
    }

    /**
     * @param array<mixed> $data
     * @param array<mixed> $expected
     */
    #[DataProvider('provideArrayReadsOnlyArraysCases')]
    public function testArrayReadsOnlyArrays(array $data, array $expected): void
    {
        $value = PageAuditArrayHelper::array($data, 'key');

        $this->assertSame($expected, $value);
    }

    public function testRowsKeepOnlyArrayRows(): void
    {
        $data = [
            'key' => [
                'first' => ['a' => 1],
                'second' => 'text',
                'third' => ['b' => 2],
                'fourth' => null
            ]
        ];

        $rows = PageAuditArrayHelper::rows($data, 'key');

        $expected = [
            ['a' => 1],
            ['b' => 2]
        ];
        $this->assertSame($expected, $rows);
    }

    public function testRowsOfMissingKeyAreEmpty(): void
    {
        $missingRows = PageAuditArrayHelper::rows([], 'key');
        $scalarRows = PageAuditArrayHelper::rows(['key' => 'text'], 'key');

        $this->assertSame([], $missingRows);
        $this->assertSame([], $scalarRows);
    }

    public static function provideStringReadsOnlyStringsCases(): Generator
    {
        yield 'string' => [
            ['key' => 'value'],
            'value'
        ];
        yield 'empty string' => [
            ['key' => ''],
            ''
        ];
        yield 'missing' => [[], 'default'];
        yield 'null' => [
            ['key' => null],
            'default'
        ];
        yield 'integer' => [
            ['key' => 5],
            'default'
        ];
        yield 'array' => [
            [
                'key' => ['value']
            ],
            'default'
        ];
    }

    public static function provideBoolIsStrictTrueCases(): Generator
    {
        yield 'true' => [
            ['key' => true],
            true
        ];
        yield 'false' => [
            ['key' => false],
            false
        ];
        yield 'missing' => [[], false];
        yield 'integer one' => [
            ['key' => 1],
            false
        ];
        yield 'string true' => [
            ['key' => 'true'],
            false
        ];
    }

    public static function provideArrayReadsOnlyArraysCases(): Generator
    {
        yield 'array' => [
            [
                'key' => ['a' => 1]
            ],
            ['a' => 1]
        ];
        yield 'empty array' => [
            [
                'key' => []
            ],
            []
        ];
        yield 'missing' => [[], []];
        yield 'string' => [
            ['key' => 'text'],
            []
        ];
        yield 'null' => [
            ['key' => null],
            []
        ];
    }
}
