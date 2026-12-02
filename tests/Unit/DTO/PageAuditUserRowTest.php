<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditUserRow;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditUserRowTest extends TestCase
{
    #[DataProvider('provideIsEnabledCases')]
    public function testIsEnabled(?string $enabled, bool $expected): void
    {
        $row = new PageAuditUserRow(id: '1', identifier: 'admin', enabled: $enabled);

        $this->assertSame($expected, $row->isEnabled());
    }

    public static function provideIsEnabledCases(): Generator
    {
        yield 'null' => [null, true];
        yield 'one' => ['1', true];
        yield 'true' => ['true', true];
        yield 'zero' => ['0', false];
        yield 'empty' => ['', false];
        yield 'false' => ['false', false];
    }
}
