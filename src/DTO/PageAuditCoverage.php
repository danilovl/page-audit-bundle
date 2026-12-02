<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditCoverage
{
    /**
     * @param list<PageAuditSkipReasonCount> $skipReasons
     */
    public function __construct(
        public int $routeCount,
        public int $testedRouteCount,
        public int $rejectedRouteCount,
        public int $failedRouteCount,
        public int $skippedRouteCount,
        public int $roleRouteCount,
        public float $testedPercent,
        public float $rejectedPercent,
        public float $failedPercent,
        public int $readCount,
        public int $readOkCount,
        public int $readErrorCount,
        public int $writeCount,
        public int $writeAcceptedCount,
        public int $writeRejectedCount,
        public int $writeErrorCount,
        public array $skipReasons
    ) {}
}
