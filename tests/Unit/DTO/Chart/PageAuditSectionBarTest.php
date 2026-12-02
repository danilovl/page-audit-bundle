<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO\Chart;

use Danilovl\PageAuditBundle\DTO\Chart\PageAuditSectionBar;
use Danilovl\PageAuditBundle\Enum\PageAuditGrade;
use PHPUnit\Framework\TestCase;

class PageAuditSectionBarTest extends TestCase
{
    public function testAddCountsGrades(): void
    {
        $bar = new PageAuditSectionBar('product');
        $bar->add(PageAuditGrade::GOOD);
        $bar->add(PageAuditGrade::GOOD);
        $bar->add(PageAuditGrade::WARNING);
        $bar->add(PageAuditGrade::CRITICAL);

        $this->assertSame(2, $bar->goodCount);
        $this->assertSame(1, $bar->warningCount);
        $this->assertSame(1, $bar->criticalCount);
        $this->assertSame(4, $bar->getTotal());
    }

    public function testCalculatePercents(): void
    {
        $bar = new PageAuditSectionBar('product');
        $bar->add(PageAuditGrade::GOOD);
        $bar->add(PageAuditGrade::WARNING);
        $bar->add(PageAuditGrade::CRITICAL);
        $bar->calculate(6);

        $this->assertSame(33.33, $bar->goodPercent);
        $this->assertSame(33.33, $bar->warningPercent);
        $this->assertSame(33.33, $bar->criticalPercent);
        $this->assertSame(50.0, $bar->widthPercent);
    }

    public function testCalculateEmptyBar(): void
    {
        $bar = new PageAuditSectionBar('product');
        $bar->calculate(0);

        $this->assertSame(0.0, $bar->goodPercent);
        $this->assertSame(0.0, $bar->warningPercent);
        $this->assertSame(0.0, $bar->criticalPercent);
        $this->assertSame(0.0, $bar->widthPercent);
    }
}
