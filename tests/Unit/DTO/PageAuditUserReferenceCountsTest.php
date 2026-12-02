<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditUserReferenceCounts;
use PHPUnit\Framework\TestCase;

class PageAuditUserReferenceCountsTest extends TestCase
{
    public function testAddSumsTotalsPerUser(): void
    {
        $counts = new PageAuditUserReferenceCounts;
        $counts->add('1', 3);
        $counts->add('1', 4);
        $counts->add('2', 5);

        $this->assertSame(7, $counts->get('1'));
        $this->assertSame(5, $counts->get('2'));
    }

    public function testUnknownUserIsZero(): void
    {
        $counts = new PageAuditUserReferenceCounts;

        $this->assertSame(0, $counts->get('42'));
    }
}
