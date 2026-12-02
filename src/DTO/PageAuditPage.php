<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditPageType,
    PageAuditUrlSource
};

readonly class PageAuditPage
{
    /**
     * @param list<PageAuditIssue> $issues
     */
    public function __construct(
        public int $index,
        public string $url,
        public string $route,
        public PageAuditPageType $type,
        public PageAuditUrlSource $source,
        public string $method,
        public int $statusCode,
        public string $contentType,
        public ?string $redirectUrl,
        public float $totalMs,
        public float $ttfbMs,
        public int $sizeBytes,
        public int $gzipSizeBytes,
        public int $elementCount,
        public int $scriptCount,
        public int $styleCount,
        public int $imageCount,
        public bool $hasMetrics,
        public float $serverMs,
        public float $bootMs,
        public float $controllerMs,
        public int $queryCount,
        public float $queryTimeMs,
        public int $repeatedQueryCount,
        public int $maxQueryRepeat,
        public float $slowestQueryMs,
        public int $memoryPeakBytes,
        public ?string $error,
        public PageAuditGrade $grade,
        public array $issues,
        public ?string $requestBody = null,
        public ?string $responseExcerpt = null,
        public ?string $errorMessage = null,
        public ?string $referer = null
    ) {}

    public function isRead(): bool
    {
        return $this->method === PageAuditQueueItem::METHOD_GET;
    }

    public function isApi(): bool
    {
        return $this->type === PageAuditPageType::API;
    }
}
