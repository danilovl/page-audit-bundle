<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssueCount,
    PageAuditPage,
    PageAuditSummary
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType
};

readonly class PageAuditSummaryFactory
{
    private const int TOP_LIMIT = 5;

    private const int ERROR_STATUS_MIN = 400;

    private const float PERCENTILE_95 = 0.95;

    /**
     * @param list<PageAuditPage> $pages
     */
    public function create(array $pages): PageAuditSummary
    {
        $pageCount = count($pages);
        $goodCount = 0;
        $warningCount = 0;
        $criticalCount = 0;
        $issueCounts = [];
        $times = [];
        $apiCount = 0;
        $errorCount = 0;
        $serverMs = 0.0;
        $totalQueries = 0;
        $maxQueries = 0;
        $totalRepeated = 0;
        $totalQueryTimeMs = 0.0;
        $totalMemory = 0;
        $maxMemory = 0;
        $totalSize = 0;

        foreach ($pages as $page) {
            $goodCount += $page->grade === PageAuditGrade::GOOD ? 1 : 0;
            $warningCount += $page->grade === PageAuditGrade::WARNING ? 1 : 0;
            $criticalCount += $page->grade === PageAuditGrade::CRITICAL ? 1 : 0;
            $times[] = $page->totalMs;
            $apiCount += $page->type === PageAuditPageType::API ? 1 : 0;
            $isError = $page->error !== null || $page->statusCode >= self::ERROR_STATUS_MIN;
            $errorCount += $isError ? 1 : 0;
            $serverMs += $page->serverMs;
            $totalQueries += $page->queryCount;
            $maxQueries = max($maxQueries, $page->queryCount);
            $totalRepeated += $page->repeatedQueryCount;
            $totalQueryTimeMs += $page->queryTimeMs;
            $totalMemory += $page->memoryPeakBytes;
            $maxMemory = max($maxMemory, $page->memoryPeakBytes);
            $totalSize += $page->sizeBytes;

            foreach ($page->issues as $issue) {
                $issueKey = $issue->type->value;
                $issueCount = $issueCounts[$issueKey] ?? new PageAuditIssueCount($issue->type);
                $issueCount->add($issue);
                $issueCounts[$issueKey] = $issueCount;
            }
        }

        sort($times);
        $divider = max($pageCount, 1);
        $timeSum = array_sum($times);
        $orderedIssueCounts = $this->orderIssueCounts($issueCounts);

        return new PageAuditSummary(
            pageCount: $pageCount,
            htmlPageCount: $pageCount - $apiCount,
            apiCount: $apiCount,
            goodCount: $goodCount,
            warningCount: $warningCount,
            criticalCount: $criticalCount,
            errorCount: $errorCount,
            goodShare: round($goodCount / $divider * 100, 1),
            avgMs: round($timeSum / $divider, 1),
            medianMs: $this->percentile($times, 0.5),
            p95Ms: $this->percentile($times, self::PERCENTILE_95),
            maxMs: $times === [] ? 0.0 : max($times),
            avgServerMs: round($serverMs / $divider, 1),
            totalQueries: $totalQueries,
            avgQueries: round($totalQueries / $divider, 1),
            maxQueries: $maxQueries,
            totalRepeatedQueries: $totalRepeated,
            totalQueryTimeMs: round($totalQueryTimeMs, 1),
            avgMemoryBytes: intdiv($totalMemory, $divider),
            maxMemoryBytes: $maxMemory,
            totalSizeBytes: $totalSize,
            avgSizeBytes: intdiv($totalSize, $divider),
            issueCounts: $orderedIssueCounts,
            slowestPages: $this->top($pages, static fn (PageAuditPage $page): float => $page->totalMs),
            heaviestQueryPages: $this->top($pages, static fn (PageAuditPage $page): float => (float) $page->queryCount)
        );
    }

    /**
     * @param array<string, PageAuditIssueCount> $issueCounts
     * @return list<PageAuditIssueCount>
     */
    private function orderIssueCounts(array $issueCounts): array
    {
        $ordered = [];
        foreach (PageAuditIssueType::cases() as $type) {
            $typeKey = $type->value;
            $issueCount = $issueCounts[$typeKey] ?? null;
            if ($issueCount !== null) {
                $ordered[] = $issueCount;
            }
        }

        return $ordered;
    }

    /**
     * @param list<float> $sortedValues
     */
    private function percentile(array $sortedValues, float $percentile): float
    {
        if ($sortedValues === []) {
            return 0.0;
        }

        $position = (int) ceil($percentile * count($sortedValues)) - 1;
        $index = max($position, 0);

        return $sortedValues[$index];
    }

    /**
     * @param list<PageAuditPage> $pages
     * @param callable(PageAuditPage): float $value
     * @return list<PageAuditPage>
     */
    private function top(array $pages, callable $value): array
    {
        usort($pages, static fn (PageAuditPage $left, PageAuditPage $right): int => $value($right) <=> $value($left));
        $top = array_slice($pages, 0, self::TOP_LIMIT);

        $positivePages = array_filter($top, static fn (PageAuditPage $page): bool => $value($page) > 0);

        return array_values($positivePages);
    }
}
