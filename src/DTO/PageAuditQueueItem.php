<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditUrlSource
};

readonly class PageAuditQueueItem
{
    public const string METHOD_GET = 'GET';

    public function __construct(
        public string $url,
        public string $route,
        public PageAuditPageType $type,
        public PageAuditUrlSource $source,
        public string $method = self::METHOD_GET,
        public ?string $body = null,
        public ?string $contentType = null,
        public int $attempt = 0,
        public ?string $referer = null,
        public PageAuditValues $files = new PageAuditValues,
        public bool $isBearer = false,
        public int $fixAttempt = 0,
        public bool $isDatabaseUrl = false,
        public bool $isQueryFilled = false
    ) {}

    public function isRead(): bool
    {
        return $this->method === self::METHOD_GET;
    }

    public function withAttempt(string $url, int $attempt): self
    {
        return new self(
            url: $url,
            route: $this->route,
            type: $this->type,
            source: $this->source,
            method: $this->method,
            body: $this->body,
            contentType: $this->contentType,
            attempt: $attempt,
            referer: $this->referer,
            files: $this->files,
            isBearer: $this->isBearer,
            fixAttempt: $this->fixAttempt,
            isDatabaseUrl: $this->isDatabaseUrl,
            isQueryFilled: $this->isQueryFilled
        );
    }

    public function withFilledQuery(string $url): self
    {
        return new self(
            url: $url,
            route: $this->route,
            type: $this->type,
            source: $this->source,
            method: $this->method,
            body: $this->body,
            contentType: $this->contentType,
            attempt: $this->attempt,
            referer: $this->referer,
            files: $this->files,
            isBearer: $this->isBearer,
            fixAttempt: $this->fixAttempt,
            isDatabaseUrl: $this->isDatabaseUrl,
            isQueryFilled: true
        );
    }

    public function withBody(?string $body, int $fixAttempt): self
    {
        return new self(
            url: $this->url,
            route: $this->route,
            type: $this->type,
            source: $this->source,
            method: $this->method,
            body: $body,
            contentType: $this->contentType,
            attempt: $this->attempt,
            referer: $this->referer,
            files: $this->files,
            isBearer: $this->isBearer,
            fixAttempt: $fixAttempt,
            isDatabaseUrl: $this->isDatabaseUrl,
            isQueryFilled: $this->isQueryFilled
        );
    }

    public function isJson(): bool
    {
        return $this->contentType !== null && str_contains($this->contentType, 'json');
    }
}
