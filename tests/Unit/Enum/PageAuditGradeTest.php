<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditGrade;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditGradeTest extends TestCase
{
    #[DataProvider('provideGradeValuesCases')]
    public function testGradeValues(
        PageAuditGrade $grade,
        string $transKey,
        string $tone,
        int $weight
    ): void {
        $actualTransKey = $grade->transKey();
        $actualTone = $grade->tone();
        $actualWeight = $grade->weight();

        $this->assertSame($transKey, $actualTransKey);
        $this->assertSame($tone, $actualTone);
        $this->assertSame($weight, $actualWeight);
    }

    public function testWeightGrowsWithSeverity(): void
    {
        $goodWeight = PageAuditGrade::GOOD->weight();
        $warningWeight = PageAuditGrade::WARNING->weight();
        $criticalWeight = PageAuditGrade::CRITICAL->weight();

        $this->assertLessThan($warningWeight, $goodWeight);
        $this->assertLessThan($criticalWeight, $warningWeight);
    }

    public static function provideGradeValuesCases(): Generator
    {
        yield 'good' => [PageAuditGrade::GOOD, 'page_audit.grade.good', 'ok', 0];
        yield 'warning' => [PageAuditGrade::WARNING, 'page_audit.grade.warning', 'warn', 1];
        yield 'critical' => [PageAuditGrade::CRITICAL, 'page_audit.grade.critical', 'bad', 2];
    }
}
