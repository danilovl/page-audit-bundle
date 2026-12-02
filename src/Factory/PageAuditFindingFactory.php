<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditCoverage,
    PageAuditFinding,
    PageAuditPage,
    PageAuditRun,
    PageAuditServerMetrics,
    PageAuditSettings,
    PageAuditSkipReasonCount
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditFindingKind,
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditSkipReason
};
use Danilovl\PageAuditBundle\Helper\PageAuditSqlHelper;

readonly class PageAuditFindingFactory
{
    private const int DETAIL_LENGTH = 300;

    private const int SERVER_ERROR_MIN = 500;

    private const string NO_RESPONSE = '—';

    private const string JSON_CONTENT_TYPE = 'json';

    private const string NUMBER_PATTERN = '~\d+~';

    private const string NUMBER_MARK = '?';

    private const int ROUTE_PASSED = 0;

    private const int ROUTE_REJECTED = 1;

    private const int ROUTE_FAILED = 2;

    public function __construct(private PageAuditSettings $settings) {}

    /**
     * @param array<int, PageAuditServerMetrics> $metricsByIndex
     * @return list<PageAuditFinding>
     */
    public function createForRun(PageAuditRun $run, array $metricsByIndex): array
    {
        $findings = [];
        foreach ($run->pages as $page) {
            $pageIndex = $page->index;
            $metrics = $metricsByIndex[$pageIndex] ?? null;
            $this->collect($findings, $page, $metrics);
        }

        return $this->sort($findings);
    }

    /**
     * @return list<PageAuditFinding>
     */
    public function createForPage(PageAuditPage $page, ?PageAuditServerMetrics $metrics): array
    {
        $findings = [];
        $this->collect($findings, $page, $metrics);

        return $this->sort($findings);
    }

    public function createCoverage(PageAuditRun $run): PageAuditCoverage
    {
        $routeStates = [];
        $readCount = 0;
        $readErrorCount = 0;
        $writeCount = 0;
        $writeRejectedCount = 0;
        $writeErrorCount = 0;

        foreach ($run->pages as $page) {
            $isRejected = $this->hasIssue($page, PageAuditIssueType::VALIDATION_FAILED);
            $isFailed = $this->isFailed($page);
            $routeName = $page->route;
            $pageState = $isFailed ? self::ROUTE_FAILED : ($isRejected ? self::ROUTE_REJECTED : self::ROUTE_PASSED);
            $routeState = $routeStates[$routeName] ?? self::ROUTE_PASSED;
            $routeStates[$routeName] = max($routeState, $pageState);

            if ($page->isRead()) {
                $readCount++;
                $readErrorCount += $isFailed ? 1 : 0;

                continue;
            }

            $writeCount++;
            $writeRejectedCount += $isRejected ? 1 : 0;
            $writeErrorCount += $isFailed ? 1 : 0;
        }

        $skippedRoutes = [];
        $reasonCounts = [];
        $roleRouteCount = 0;
        foreach ($run->skippedRoutes as $skippedRoute) {
            $routeName = $skippedRoute->route;
            $isCounted = isset($routeStates[$routeName]) || isset($skippedRoutes[$routeName]);
            if ($isCounted) {
                continue;
            }

            $skippedRoutes[$routeName] = true;
            $isRoleRoute = $skippedRoute->reason === PageAuditSkipReason::ROLE;
            if ($isRoleRoute) {
                $roleRouteCount++;

                continue;
            }

            $reasonKey = $skippedRoute->reason->value;
            $reasonCount = $reasonCounts[$reasonKey] ?? new PageAuditSkipReasonCount($skippedRoute->reason);
            $reasonCount->count++;
            $reasonCounts[$reasonKey] = $reasonCount;
        }

        $skipReasons = array_values($reasonCounts);
        usort($skipReasons, static fn (PageAuditSkipReasonCount $left, PageAuditSkipReasonCount $right): int => $right->count <=> $left->count);

        $stateCounts = array_count_values($routeStates);
        $testedRouteCount = $stateCounts[self::ROUTE_PASSED] ?? 0;
        $rejectedRouteCount = $stateCounts[self::ROUTE_REJECTED] ?? 0;
        $failedRouteCount = $stateCounts[self::ROUTE_FAILED] ?? 0;
        $openedRouteCount = count($routeStates);
        $skippedRouteCount = count($skippedRoutes) - $roleRouteCount;
        $routeCount = $openedRouteCount + $skippedRouteCount;
        $divider = max($routeCount, 1);

        return new PageAuditCoverage(
            routeCount: $routeCount,
            testedRouteCount: $testedRouteCount,
            rejectedRouteCount: $rejectedRouteCount,
            failedRouteCount: $failedRouteCount,
            skippedRouteCount: $skippedRouteCount,
            roleRouteCount: $roleRouteCount,
            testedPercent: round($testedRouteCount / $divider * 100, 1),
            rejectedPercent: round($rejectedRouteCount / $divider * 100, 1),
            failedPercent: round($failedRouteCount / $divider * 100, 1),
            readCount: $readCount,
            readOkCount: $readCount - $readErrorCount,
            readErrorCount: $readErrorCount,
            writeCount: $writeCount,
            writeAcceptedCount: $writeCount - $writeRejectedCount - $writeErrorCount,
            writeRejectedCount: $writeRejectedCount,
            writeErrorCount: $writeErrorCount,
            skipReasons: $skipReasons
        );
    }

    /**
     * @param array<string, PageAuditFinding> $findings
     */
    private function collect(
        array &$findings,
        PageAuditPage $page,
        ?PageAuditServerMetrics $metrics
    ): void {
        $exception = $metrics?->exception;
        $isFailed = $this->isFailed($page);

        if ($isFailed && $exception !== null) {
            $location = $exception->getApplicationFrame() ?? $exception->getLocation();
            $message = mb_substr($exception->message, 0, self::DETAIL_LENGTH);
            $title = $exception->getShortClass();
            $key = 'exception|' . $exception->class . '|' . $location;
            $finding = $findings[$key] ?? new PageAuditFinding(PageAuditFindingKind::EXCEPTION, PageAuditGrade::CRITICAL, $title, $message, $location);
            $finding->add($page, 1.0, PageAuditGrade::CRITICAL);
            $findings[$key] = $finding;
        }

        if ($isFailed && $exception === null) {
            $this->addHttpError($findings, $page);
        }

        $isRejected = $this->hasIssue($page, PageAuditIssueType::VALIDATION_FAILED);
        if ($isRejected) {
            $this->addRejected($findings, $page);
        }

        if ($metrics === null) {
            return;
        }

        $this->addQueries($findings, $page, $metrics);
        $this->addExternalCalls($findings, $page, $metrics);
    }

    /**
     * @param array<string, PageAuditFinding> $findings
     */
    private function addHttpError(array &$findings, PageAuditPage $page): void
    {
        $title = $page->statusCode > 0 ? 'HTTP ' . $page->statusCode : self::NO_RESPONSE;
        $detail = $page->errorMessage ?? $page->error ?? '';
        $detail = mb_substr($detail, 0, self::DETAIL_LENGTH);
        $isServerError = $page->statusCode >= self::SERVER_ERROR_MIN || $page->statusCode === 0;
        $grade = $isServerError ? PageAuditGrade::CRITICAL : PageAuditGrade::WARNING;
        $normalizedDetail = preg_replace(self::NUMBER_PATTERN, self::NUMBER_MARK, $detail) ?? $detail;
        $key = 'http|' . $title . '|' . $normalizedDetail;
        $finding = $findings[$key] ?? new PageAuditFinding(PageAuditFindingKind::HTTP_ERROR, $grade, $title, $detail);
        $finding->add($page, 1.0, $grade);
        $findings[$key] = $finding;
    }

    /**
     * @param array<string, PageAuditFinding> $findings
     */
    private function addRejected(array &$findings, PageAuditPage $page): void
    {
        $isJson = str_contains($page->contentType, self::JSON_CONTENT_TYPE);
        $excerpt = $isJson ? $page->errorMessage ?? $page->responseExcerpt : $page->responseExcerpt ?? $page->errorMessage;
        $lines = explode("\n", $excerpt ?? '');
        $firstLine = mb_trim($lines[0]);
        $detail = mb_substr($firstLine, 0, self::DETAIL_LENGTH);
        $title = $page->method . ' ' . $page->route;
        $key = 'rejected|' . $title;
        $finding = $findings[$key] ?? new PageAuditFinding(PageAuditFindingKind::NOT_TESTED, PageAuditGrade::WARNING, $title, $detail);
        $finding->add($page, 1.0, PageAuditGrade::WARNING);
        $findings[$key] = $finding;
    }

    /**
     * @param array<string, PageAuditFinding> $findings
     */
    private function addQueries(
        array &$findings,
        PageAuditPage $page,
        PageAuditServerMetrics $metrics
    ): void {
        $thresholds = $this->settings->thresholds;
        $ignoreTablePattern = $this->settings->heuristics->readWriteIgnoreTablePattern;

        foreach ($metrics->queries as $query) {
            $table = PageAuditSqlHelper::table($query->sql) ?? 'SQL';
            $writeStatement = null;

            if ($page->isRead()) {
                $writeStatement = PageAuditSqlHelper::writeStatement($query->sql, $ignoreTablePattern);
            }

            if ($writeStatement !== null) {
                $key = 'write|' . $query->sql;
                $finding = $findings[$key] ?? new PageAuditFinding(PageAuditFindingKind::WRITE_ON_READ, PageAuditGrade::WARNING, $writeStatement, $query->sql);
                $finding->add($page, (float) $query->count, PageAuditGrade::WARNING);
                $findings[$key] = $finding;
            }

            $isRepeated = $query->count >= $thresholds->repeatWarning;
            if ($isRepeated) {
                $grade = $query->count >= $thresholds->repeatCritical ? PageAuditGrade::CRITICAL : PageAuditGrade::WARNING;
                $key = 'repeat|' . $query->sql;
                $finding = $findings[$key] ?? new PageAuditFinding(PageAuditFindingKind::REPEATED_QUERY, $grade, $table, $query->sql);
                $finding->add($page, (float) $query->count, $grade);
                $findings[$key] = $finding;
            }

            $isSlow = $query->maxMs >= $thresholds->slowQueryMs;
            if ($isSlow) {
                $key = 'slow|' . $query->sql;
                $finding = $findings[$key] ?? new PageAuditFinding(PageAuditFindingKind::SLOW_QUERY, PageAuditGrade::WARNING, $table, $query->sql);
                $finding->add($page, $query->maxMs, PageAuditGrade::WARNING);
                $findings[$key] = $finding;
            }
        }
    }

    /**
     * @param array<string, PageAuditFinding> $findings
     */
    private function addExternalCalls(
        array &$findings,
        PageAuditPage $page,
        PageAuditServerMetrics $metrics
    ): void {
        foreach ($metrics->externalCalls as $call) {
            $parts = explode(' ', $call, 2);
            $url = $parts[1] ?? $call;
            $host = parse_url($url, PHP_URL_HOST);
            $title = is_string($host) ? $host : $url;
            $key = 'external|' . $title;
            $finding = $findings[$key] ?? new PageAuditFinding(PageAuditFindingKind::EXTERNAL_HTTP, PageAuditGrade::WARNING, $title, $call);
            $finding->add($page, 1.0, PageAuditGrade::WARNING);
            $findings[$key] = $finding;
        }
    }

    private function isFailed(PageAuditPage $page): bool
    {
        return $this->hasIssue($page, PageAuditIssueType::STATUS) || $this->hasIssue($page, PageAuditIssueType::REQUEST_FAILED);
    }

    private function hasIssue(PageAuditPage $page, PageAuditIssueType $type): bool
    {
        foreach ($page->issues as $issue) {
            if ($issue->type === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, PageAuditFinding> $findings
     * @return list<PageAuditFinding>
     */
    private function sort(array $findings): array
    {
        $list = array_values($findings);
        usort($list, $this->compare(...));

        return $list;
    }

    private function compare(PageAuditFinding $left, PageAuditFinding $right): int
    {
        $leftGrade = $left->grade->weight();
        $rightGrade = $right->grade->weight();
        $leftOrder = $left->kind->order();
        $rightOrder = $right->kind->order();

        return [$rightGrade, $leftOrder, $right->pageCount, $right->maxValue] <=> [$leftGrade, $rightOrder, $left->pageCount, $left->maxValue];
    }
}
