<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditQueryStat;
use PHPUnit\Framework\TestCase;

class PageAuditQueryStatTest extends TestCase
{
    public function testAddAccumulatesDurations(): void
    {
        $stat = new PageAuditQueryStat;
        $stat->add(2.5);
        $stat->add(7.0);
        $stat->add(1.5);

        $this->assertSame(3, $stat->count);
        $this->assertSame(11.0, $stat->totalMs);
        $this->assertSame(7.0, $stat->maxMs);
    }

    public function testEmptyStatIsZero(): void
    {
        $stat = new PageAuditQueryStat;

        $this->assertSame(0, $stat->count);
        $this->assertSame(0.0, $stat->totalMs);
        $this->assertSame(0.0, $stat->maxMs);
    }
}
