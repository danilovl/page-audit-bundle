<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditIssueCount
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType
};
use PHPUnit\Framework\TestCase;

class PageAuditIssueCountTest extends TestCase
{
    public function testAddSplitsByGrade(): void
    {
        $count = new PageAuditIssueCount(PageAuditIssueType::SLOW_RESPONSE);
        $warningIssue = $this->createIssue(PageAuditGrade::WARNING);
        $criticalIssue = $this->createIssue(PageAuditGrade::CRITICAL);
        $count->add($warningIssue);
        $count->add($warningIssue);
        $count->add($criticalIssue);

        $this->assertSame(2, $count->warningCount);
        $this->assertSame(1, $count->criticalCount);
        $this->assertSame(3, $count->getTotal());
    }

    public function testEmptyTotalIsZero(): void
    {
        $count = new PageAuditIssueCount(PageAuditIssueType::STATUS);

        $this->assertSame(0, $count->getTotal());
    }

    private function createIssue(PageAuditGrade $grade): PageAuditIssue
    {
        return new PageAuditIssue(
            type: PageAuditIssueType::SLOW_RESPONSE,
            grade: $grade,
            value: '1200 ms'
        );
    }
}
