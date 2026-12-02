<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

class PageAuditUrlHelper
{
    private const array SCHEMES = ['http', 'https'];

    private const string SEPARATOR = '/';

    public static function baseUrl(string $url): ?string
    {
        $url = mb_trim($url);
        $url = mb_rtrim($url, self::SEPARATOR);
        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        $scheme = mb_strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';
        $hasExtra = isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']);
        $isValid = in_array($scheme, self::SCHEMES, true) && $host !== '' && !$hasExtra;
        $hasMark = str_contains($url, '?') || str_contains($url, '#');

        return $isValid && !$hasMark ? $url : null;
    }
}
