<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditHttpRequest
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $id,
        public string $method,
        public string $url,
        public array $headers,
        public ?string $body = null,
        public bool $isSessionUsed = false
    ) {}
}
