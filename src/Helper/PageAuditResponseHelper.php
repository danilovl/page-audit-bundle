<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

use Danilovl\PageAuditBundle\DTO\PageAuditResponse;

class PageAuditResponseHelper
{
    public static function failed(string $error): PageAuditResponse
    {
        return new PageAuditResponse(
            statusCode: 0,
            contentType: '',
            location: null,
            setCookies: [],
            body: '',
            totalMs: 0.0,
            ttfbMs: 0.0,
            error: $error
        );
    }

    /**
     * @param array<string, list<string>> $headers
     */
    public static function create(
        int $statusCode,
        array $headers,
        string $body,
        float $totalMs,
        float $ttfbMs,
        bool $isSessionUsed
    ): PageAuditResponse {
        return new PageAuditResponse(
            statusCode: $statusCode,
            contentType: $headers['content-type'][0] ?? '',
            location: $headers['location'][0] ?? null,
            setCookies: $headers['set-cookie'] ?? [],
            body: $body,
            totalMs: $totalMs,
            ttfbMs: $ttfbMs,
            isSessionUsed: $isSessionUsed
        );
    }

    public static function milliseconds(mixed $seconds): float
    {
        $value = is_numeric($seconds) ? (float) $seconds * 1_000 : 0.0;

        return round($value, 2);
    }
}
