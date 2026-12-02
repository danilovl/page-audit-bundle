<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditResponse
{
    /**
     * @param list<string> $setCookies
     */
    public function __construct(
        public int $statusCode,
        public string $contentType,
        public ?string $location,
        public array $setCookies,
        public string $body,
        public float $totalMs,
        public float $ttfbMs,
        public ?string $error = null,
        public bool $isSessionUsed = false
    ) {}
}
