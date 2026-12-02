<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditHtmlStats,
    PageAuditIssue,
    PageAuditPage,
    PageAuditQueueItem,
    PageAuditResponse,
    PageAuditServerMetrics,
    PageAuditSettings,
    PageAuditThresholds
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType
};
use Danilovl\PageAuditBundle\Helper\{
    PageAuditFormatHelper,
    PageAuditHtmlHelper,
    PageAuditSqlHelper
};

readonly class PageAuditPageFactory
{
    private const int GZIP_LEVEL = 6;

    private const int ERROR_MIN = 400;

    private const array VALIDATION_STATUSES = [400, 422];

    private const string JSON_CONTENT_TYPE = 'json';

    private const int EXCERPT_LENGTH = 2_000;

    private const int MESSAGE_LENGTH = 300;

    private const string TITLE_PATTERN = '~<title>(.*?)</title>~is';

    public function __construct(private PageAuditSettings $settings) {}

    public function create(
        int $index,
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics,
        PageAuditThresholds $thresholds
    ): PageAuditPage {
        $isHtml = PageAuditHtmlHelper::isHtml($response->contentType);
        $htmlStats = $isHtml ? PageAuditHtmlHelper::stats($response->body) : new PageAuditHtmlStats;
        $sizeBytes = mb_strlen($response->body, '8bit');
        $gzipBody = gzencode($response->body, self::GZIP_LEVEL);
        $gzipSizeBytes = $gzipBody === false ? $sizeBytes : mb_strlen($gzipBody, '8bit');

        $issues = $this->createIssues($item, $response, $metrics, $htmlStats, $sizeBytes, $thresholds);
        $grade = PageAuditGrade::GOOD;
        foreach ($issues as $issue) {
            $isWorse = $issue->grade->weight() > $grade->weight();
            $grade = $isWorse ? $issue->grade : $grade;
        }

        return new PageAuditPage(
            index: $index,
            url: $item->url,
            route: $metrics->route ?? $item->route,
            type: $item->type,
            source: $item->source,
            method: $item->method,
            statusCode: $response->statusCode,
            contentType: $response->contentType,
            redirectUrl: $response->location,
            totalMs: $response->totalMs,
            ttfbMs: $response->ttfbMs,
            sizeBytes: $sizeBytes,
            gzipSizeBytes: $gzipSizeBytes,
            elementCount: $htmlStats->elementCount,
            scriptCount: $htmlStats->scriptCount,
            styleCount: $htmlStats->styleCount,
            imageCount: $htmlStats->imageCount,
            hasMetrics: $metrics !== null,
            serverMs: $metrics->totalMs ?? 0.0,
            bootMs: $metrics->bootMs ?? 0.0,
            controllerMs: $metrics->controllerMs ?? 0.0,
            queryCount: $metrics->queryCount ?? 0,
            queryTimeMs: $metrics->queryTimeMs ?? 0.0,
            repeatedQueryCount: $metrics?->repeatedQueryCount() ?? 0,
            maxQueryRepeat: $metrics?->maxQueryRepeat() ?? 0,
            slowestQueryMs: $metrics?->slowestQueryMs() ?? 0.0,
            memoryPeakBytes: $metrics->memoryPeakBytes ?? 0,
            error: $response->error,
            grade: $grade,
            issues: $issues,
            requestBody: $this->requestBody($item),
            responseExcerpt: $this->responseExcerpt($item, $response, $metrics),
            errorMessage: $this->errorMessage($response, $metrics),
            referer: $item->referer
        );
    }

    private function requestBody(PageAuditQueueItem $item): ?string
    {
        if ($item->body === null || $item->body === '') {
            return null;
        }

        $isJson = $item->contentType !== null && str_contains($item->contentType, self::JSON_CONTENT_TYPE);
        $body = $isJson ? $item->body : urldecode(str_replace('&', "\n", $item->body));

        return mb_substr($body, 0, self::EXCERPT_LENGTH);
    }

    private function errorMessage(PageAuditResponse $response, ?PageAuditServerMetrics $metrics): ?string
    {
        $exception = $metrics?->exception;
        if ($exception !== null) {
            $message = $exception->getShortClass() . ': ' . $exception->message;

            return mb_substr($message, 0, self::MESSAGE_LENGTH);
        }

        if ($response->error !== null) {
            return mb_substr($response->error, 0, self::MESSAGE_LENGTH);
        }

        if ($response->statusCode < self::ERROR_MIN) {
            return null;
        }

        $data = json_decode($response->body, true);
        if (is_array($data)) {
            $detail = $data['detail'] ?? $data['message'] ?? $data['error'] ?? $data['title'] ?? null;

            return is_string($detail) ? mb_substr($detail, 0, self::MESSAGE_LENGTH) : null;
        }

        $isTitle = preg_match(self::TITLE_PATTERN, $response->body, $matches) === 1;
        if (!$isTitle) {
            return null;
        }

        $title = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
        $title = preg_replace('~\s+~', ' ', $title) ?? $title;
        $title = mb_trim($title);

        return $title === '' ? null : mb_substr($title, 0, self::MESSAGE_LENGTH);
    }

    private function responseExcerpt(
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics
    ): ?string {
        $isReadError = $item->isRead() && $response->statusCode >= self::ERROR_MIN;
        $isReadJsonError = $isReadError && str_contains($response->contentType, self::JSON_CONTENT_TYPE);
        if ($isReadJsonError) {
            return mb_substr($response->body, 0, self::EXCERPT_LENGTH);
        }

        if ($item->isRead()) {
            return null;
        }

        $formErrors = $metrics->formErrors ?? [];
        if ($formErrors !== []) {
            $excerpt = implode("\n", $formErrors);

            return mb_substr($excerpt, 0, self::EXCERPT_LENGTH);
        }

        if ($response->body === '') {
            return null;
        }

        $isJson = str_contains($response->contentType, self::JSON_CONTENT_TYPE);
        if ($isJson) {
            return mb_substr($response->body, 0, self::EXCERPT_LENGTH);
        }

        preg_match_all($this->settings->heuristics->htmlFormErrorMessagePattern, $response->body, $matches);
        $messages = [];
        foreach ($matches[1] as $match) {
            $text = strip_tags($match);
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
            $text = mb_trim($text);
            if ($text !== '') {
                $messages[$text] = true;
            }
        }

        if ($messages === []) {
            return null;
        }

        $messageTexts = array_keys($messages);
        $excerpt = implode("\n", $messageTexts);

        return mb_substr($excerpt, 0, self::EXCERPT_LENGTH);
    }

    /**
     * @return list<PageAuditIssue>
     */
    private function createIssues(
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics,
        PageAuditHtmlStats $htmlStats,
        int $sizeBytes,
        PageAuditThresholds $thresholds
    ): array {
        if ($response->error !== null) {
            $issue = new PageAuditIssue(PageAuditIssueType::REQUEST_FAILED, PageAuditGrade::CRITICAL, $response->error);

            return [$issue];
        }

        $issues = [];
        $statusCode = $response->statusCode;
        $isError = $statusCode >= self::ERROR_MIN;
        $isValidationFailed = $this->isValidationFailed($item, $response, $metrics);
        if ($isValidationFailed) {
            $issues[] = new PageAuditIssue(PageAuditIssueType::VALIDATION_FAILED, PageAuditGrade::WARNING, (string) $statusCode);
        } elseif ($isError) {
            $issues[] = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, (string) $statusCode);
        }

        $issues[] = $this->compare(
            type: PageAuditIssueType::SLOW_RESPONSE,
            value: $response->totalMs,
            warning: $thresholds->timeWarningMs,
            critical: $thresholds->timeCriticalMs,
            formatter: PageAuditFormatHelper::milliseconds(...)
        );

        $issues[] = $this->compare(
            type: PageAuditIssueType::LARGE_RESPONSE,
            value: $sizeBytes,
            warning: $thresholds->sizeWarningBytes,
            critical: $thresholds->sizeCriticalBytes,
            formatter: PageAuditFormatHelper::bytes(...)
        );

        $issues[] = $this->compare(
            type: PageAuditIssueType::LARGE_DOM,
            value: $htmlStats->elementCount,
            warning: $thresholds->elementWarning,
            critical: $thresholds->elementCritical,
            formatter: PageAuditFormatHelper::number(...)
        );

        if ($metrics === null) {
            $issues[] = new PageAuditIssue(PageAuditIssueType::NO_METRICS, PageAuditGrade::WARNING, '');

            $filteredIssues = array_filter($issues);

            return array_values($filteredIssues);
        }

        $externalCallCount = count($metrics->externalCalls);
        if ($externalCallCount > 0) {
            $issues[] = new PageAuditIssue(PageAuditIssueType::EXTERNAL_HTTP, PageAuditGrade::WARNING, (string) $externalCallCount);
        }

        $writeQueryCount = 0;

        if ($item->isRead()) {
            $writeQueryCount = $this->countWriteQueries($metrics);
        }

        if ($writeQueryCount > 0) {
            $issues[] = new PageAuditIssue(PageAuditIssueType::WRITE_ON_READ, PageAuditGrade::WARNING, (string) $writeQueryCount);
        }

        $issues[] = $this->compare(
            type: PageAuditIssueType::MANY_QUERIES,
            value: $metrics->queryCount,
            warning: $thresholds->queryWarning,
            critical: $thresholds->queryCritical,
            formatter: PageAuditFormatHelper::number(...)
        );

        $issues[] = $this->compare(
            type: PageAuditIssueType::REPEATED_QUERIES,
            value: $metrics->maxQueryRepeat(),
            warning: $thresholds->repeatWarning,
            critical: $thresholds->repeatCritical,
            formatter: PageAuditFormatHelper::times(...)
        );

        $issues[] = $this->compare(
            type: PageAuditIssueType::SLOW_DATABASE,
            value: $metrics->queryTimeMs,
            warning: $thresholds->queryTimeWarningMs,
            critical: $thresholds->queryTimeCriticalMs,
            formatter: PageAuditFormatHelper::milliseconds(...)
        );

        $issues[] = $this->compare(
            type: PageAuditIssueType::SLOW_QUERY,
            value: $metrics->slowestQueryMs(),
            warning: $thresholds->slowQueryMs,
            critical: PHP_INT_MAX,
            formatter: PageAuditFormatHelper::milliseconds(...)
        );

        $issues[] = $this->compare(
            type: PageAuditIssueType::HIGH_MEMORY,
            value: $metrics->memoryPeakBytes,
            warning: $thresholds->memoryWarningBytes,
            critical: $thresholds->memoryCriticalBytes,
            formatter: PageAuditFormatHelper::bytes(...)
        );

        $filteredIssues = array_filter($issues);

        return array_values($filteredIssues);
    }

    private function countWriteQueries(PageAuditServerMetrics $metrics): int
    {
        $ignorePattern = $this->settings->heuristics->readWriteIgnoreTablePattern;
        $count = 0;
        foreach ($metrics->queries as $query) {
            $statement = PageAuditSqlHelper::writeStatement($query->sql, $ignorePattern);
            $count += $statement === null ? 0 : $query->count;
        }

        return $count;
    }

    private function isValidationFailed(
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics
    ): bool {
        if ($item->isRead()) {
            return false;
        }

        $hasServerFormErrors = $metrics !== null && $metrics->formErrors !== [];
        if ($hasServerFormErrors) {
            return true;
        }

        $isRejected = in_array($response->statusCode, self::VALIDATION_STATUSES, true);
        $isHtml = PageAuditHtmlHelper::isHtml($response->contentType);
        $hasFormErrors = $isHtml && preg_match($this->settings->heuristics->htmlFormErrorPattern, $response->body) === 1;

        return $isRejected || $hasFormErrors;
    }

    /**
     * @param callable(int|float): string $formatter
     */
    private function compare(
        PageAuditIssueType $type,
        int|float $value,
        int $warning,
        int $critical,
        callable $formatter
    ): ?PageAuditIssue {
        if ($value < $warning) {
            return null;
        }

        $isCritical = $value >= $critical;
        $grade = $isCritical ? PageAuditGrade::CRITICAL : PageAuditGrade::WARNING;
        $limit = $isCritical ? $critical : $warning;

        return new PageAuditIssue(
            type: $type,
            grade: $grade,
            value: $formatter($value),
            limit: $formatter($limit)
        );
    }
}
