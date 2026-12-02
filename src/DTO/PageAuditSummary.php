<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditSummary
{
    /**
     * @param list<PageAuditIssueCount> $issueCounts
     * @param list<PageAuditPage> $slowestPages
     * @param list<PageAuditPage> $heaviestQueryPages
     */
    public function __construct(
        public int $pageCount,
        public int $htmlPageCount,
        public int $apiCount,
        public int $goodCount,
        public int $warningCount,
        public int $criticalCount,
        public int $errorCount,
        public float $goodShare,
        public float $avgMs,
        public float $medianMs,
        public float $p95Ms,
        public float $maxMs,
        public float $avgServerMs,
        public int $totalQueries,
        public float $avgQueries,
        public int $maxQueries,
        public int $totalRepeatedQueries,
        public float $totalQueryTimeMs,
        public int $avgMemoryBytes,
        public int $maxMemoryBytes,
        public int $totalSizeBytes,
        public int $avgSizeBytes,
        public array $issueCounts,
        public array $slowestPages,
        public array $heaviestQueryPages
    ) {}
}
