<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditIssueCount,
    PageAuditPage
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType
};
use Danilovl\PageAuditBundle\Factory\PageAuditSummaryFactory;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditPageTrait;
use PHPUnit\Framework\TestCase;

class PageAuditSummaryFactoryTest extends TestCase
{
    use PageAuditPageTrait;

    private PageAuditSummaryFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new PageAuditSummaryFactory;
    }

    public function testEmptyPages(): void
    {
        $summary = $this->factory->create([]);

        $this->assertSame(0, $summary->pageCount);
        $this->assertSame(0.0, $summary->goodShare);
        $this->assertSame(0.0, $summary->avgMs);
        $this->assertSame(0.0, $summary->medianMs);
        $this->assertSame(0.0, $summary->p95Ms);
        $this->assertSame(0.0, $summary->maxMs);
        $this->assertSame(0, $summary->avgMemoryBytes);
        $this->assertSame([], $summary->issueCounts);
        $this->assertSame([], $summary->slowestPages);
        $this->assertSame([], $summary->heaviestQueryPages);
    }

    public function testCountsGradesAndTypes(): void
    {
        $pages = [
            $this->createPage(index: 0, grade: PageAuditGrade::GOOD),
            $this->createPage(index: 1, grade: PageAuditGrade::GOOD, type: PageAuditPageType::API),
            $this->createPage(index: 2, grade: PageAuditGrade::WARNING, statusCode: 404),
            $this->createPage(index: 3, grade: PageAuditGrade::CRITICAL, error: 'Timeout', statusCode: 0)
        ];

        $summary = $this->factory->create($pages);

        $this->assertSame(4, $summary->pageCount);
        $this->assertSame(3, $summary->htmlPageCount);
        $this->assertSame(1, $summary->apiCount);
        $this->assertSame(2, $summary->goodCount);
        $this->assertSame(1, $summary->warningCount);
        $this->assertSame(1, $summary->criticalCount);
        $this->assertSame(2, $summary->errorCount);
        $this->assertSame(50.0, $summary->goodShare);
    }

    public function testTimePercentiles(): void
    {
        $pages = [];
        for ($index = 1; $index <= 20; $index++) {
            $totalMs = (float) ($index * 10);
            $pages[] = $this->createPage(index: $index, totalMs: $totalMs);
        }

        $summary = $this->factory->create($pages);

        $this->assertSame(105.0, $summary->avgMs);
        $this->assertSame(100.0, $summary->medianMs);
        $this->assertSame(190.0, $summary->p95Ms);
        $this->assertSame(200.0, $summary->maxMs);
    }

    public function testTotalsAndAverages(): void
    {
        $firstPage = $this->createPage(
            index: 0,
            serverMs: 30.0,
            queryCount: 10,
            queryTimeMs: 5.25,
            repeatedQueryCount: 3,
            memoryPeakBytes: 1_000,
            sizeBytes: 300
        );
        $secondPage = $this->createPage(
            index: 1,
            serverMs: 10.0,
            queryCount: 5,
            queryTimeMs: 2.5,
            repeatedQueryCount: 1,
            memoryPeakBytes: 3_001,
            sizeBytes: 101
        );
        $pages = [
            $firstPage,
            $secondPage
        ];

        $summary = $this->factory->create($pages);

        $this->assertSame(20.0, $summary->avgServerMs);
        $this->assertSame(15, $summary->totalQueries);
        $this->assertSame(7.5, $summary->avgQueries);
        $this->assertSame(10, $summary->maxQueries);
        $this->assertSame(4, $summary->totalRepeatedQueries);
        $this->assertSame(7.8, $summary->totalQueryTimeMs);
        $this->assertSame(2_000, $summary->avgMemoryBytes);
        $this->assertSame(3_001, $summary->maxMemoryBytes);
        $this->assertSame(401, $summary->totalSizeBytes);
        $this->assertSame(200, $summary->avgSizeBytes);
    }

    public function testIssueCountsInEnumOrder(): void
    {
        $slowWarning = new PageAuditIssue(PageAuditIssueType::SLOW_RESPONSE, PageAuditGrade::WARNING, '600 ms');
        $slowCritical = new PageAuditIssue(PageAuditIssueType::SLOW_RESPONSE, PageAuditGrade::CRITICAL, '2 s');
        $status = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '500');
        $pages = [
            $this->createPage(index: 0, issues: [$slowWarning]),
            $this->createPage(index: 1, issues: [$slowCritical, $status])
        ];

        $summary = $this->factory->create($pages);

        $types = array_map(static fn (PageAuditIssueCount $count): PageAuditIssueType => $count->type, $summary->issueCounts);
        $this->assertSame([PageAuditIssueType::STATUS, PageAuditIssueType::SLOW_RESPONSE], $types);
        $slowCount = $summary->issueCounts[1];
        $this->assertSame(1, $slowCount->warningCount);
        $this->assertSame(1, $slowCount->criticalCount);
        $this->assertSame(2, $slowCount->getTotal());
    }

    public function testTopPagesLimitedAndPositive(): void
    {
        $pages = [];
        for ($index = 0; $index < 7; $index++) {
            $totalMs = (float) ($index * 100);
            $pages[] = $this->createPage(index: $index, totalMs: $totalMs, queryCount: $index % 2);
        }

        $summary = $this->factory->create($pages);

        $slowestIndexes = array_map(static fn (PageAuditPage $page): int => $page->index, $summary->slowestPages);
        $queryIndexes = array_map(static fn (PageAuditPage $page): int => $page->index, $summary->heaviestQueryPages);
        $this->assertSame([6, 5, 4, 3, 2], $slowestIndexes);
        $this->assertSame([1, 3, 5], $queryIndexes);
    }
}
