<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditRunPhase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunPhaseTest extends TestCase
{
    #[DataProvider('provideTransKeyCases')]
    public function testTransKey(PageAuditRunPhase $phase, string $expected): void
    {
        $transKey = $phase->transKey();

        $this->assertSame($expected, $transKey);
    }

    public static function provideTransKeyCases(): Generator
    {
        yield 'prepare' => [PageAuditRunPhase::PREPARE, 'page_audit.phase.prepare'];
        yield 'read' => [PageAuditRunPhase::READ, 'page_audit.phase.read'];
        yield 'write' => [PageAuditRunPhase::WRITE, 'page_audit.phase.write'];
        yield 'delete' => [PageAuditRunPhase::DELETE, 'page_audit.phase.delete'];
    }
}
