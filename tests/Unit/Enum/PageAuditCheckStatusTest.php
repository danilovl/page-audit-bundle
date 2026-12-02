<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditCheckStatus;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditCheckStatusTest extends TestCase
{
    #[DataProvider('provideToneCases')]
    public function testTone(PageAuditCheckStatus $status, string $expected): void
    {
        $tone = $status->tone();

        $this->assertSame($expected, $tone);
    }

    public static function provideToneCases(): Generator
    {
        yield 'ok' => [PageAuditCheckStatus::OK, 'ok'];
        yield 'warning' => [PageAuditCheckStatus::WARNING, 'warn'];
        yield 'error' => [PageAuditCheckStatus::ERROR, 'bad'];
        yield 'info' => [PageAuditCheckStatus::INFO, 'muted'];
    }
}
