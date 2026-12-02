<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditPageType;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditPageTypeTest extends TestCase
{
    #[DataProvider('provideTransKeyCases')]
    public function testTransKey(PageAuditPageType $type, string $expected): void
    {
        $transKey = $type->transKey();

        $this->assertSame($expected, $transKey);
    }

    public static function provideTransKeyCases(): Generator
    {
        yield 'page' => [PageAuditPageType::PAGE, 'page_audit.type.page'];
        yield 'api' => [PageAuditPageType::API, 'page_audit.type.api'];
    }
}
