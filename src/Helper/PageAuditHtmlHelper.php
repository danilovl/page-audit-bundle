<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditHtmlStats,
    PageAuditPageData,
    PageAuditValues
};

class PageAuditHtmlHelper
{
    private const string HTML_CONTENT_TYPE = 'text/html';

    private const array SKIPPED_SCHEMES = ['mailto:', 'tel:', 'javascript:', 'data:'];

    private const string HREF_PATTERN = '~\bhref\s*=\s*(["\'])(.*?)\1~is';

    private const string QUOTED_PATH_PATTERN = '~(?:["\']|&quot;)(/[A-Za-z0-9_\-./%?=&;:,+]*)(?:["\']|&quot;)~';

    private const string SELECT_PATTERN = '~<select\b[^>]*\bname\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</select>~is';

    private const string OPTION_VALUE_PATTERN = '~<option\b[^>]*\bvalue\s*=\s*["\']([^"\']+)["\']~i';

    private const string FIELD_SEGMENT_PATTERN = '~\[([^\[\]]+)\](?:\[\])?$~';

    private const string DATA_ATTRIBUTE_PATTERN = '~\sdata-([a-z0-9\-]+)\s*=\s*(["\'])(.*?)\2~is';

    private const string META_CSRF_PATTERN = '~<meta[^>]+name\s*=\s*["\'](?:csrf[-_]token|_token|xsrf[-_]token)["\'][^>]*content\s*=\s*["\']([^"\']+)["\']~i';

    private const string TOKEN_NAME_PATTERN = '~csrf|xsrf|(^|[-_])token$~i';

    private const string TOKEN_VALUE_PATTERN = '#^[A-Za-z0-9_\-.~+/=]{16,}$#';

    private const string ASSET_PATTERN = '~\.(css|js|map|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|eot|mp4|webm|pdf|zip)(\?|$)~i';

    private const int MAX_URLS = 500;

    private const int MAX_VALUES = 300;

    private const int MAX_VALUE_LENGTH = 200;

    private const int MAX_DEPTH = 5;

    public static function isHtml(string $contentType): bool
    {
        return str_contains($contentType, self::HTML_CONTENT_TYPE);
    }

    public static function stats(string $html): PageAuditHtmlStats
    {
        return new PageAuditHtmlStats(
            elementCount: self::count('~<[a-zA-Z][a-zA-Z0-9-]*[\s>/]~', $html),
            scriptCount: self::count('~<script\b~i', $html),
            styleCount: self::count('~<link\b[^>]*rel=["\']?stylesheet~i', $html),
            imageCount: self::count('~<img\b~i', $html)
        );
    }

    /**
     * @return list<string>
     */
    public static function links(string $html, string $baseUrl): array
    {
        preg_match_all(self::HREF_PATTERN, $html, $matches);
        $baseHost = parse_url($baseUrl, PHP_URL_HOST);

        return self::localUrls($matches[2], $baseHost);
    }

    public static function pageData(string $html, string $baseUrl): PageAuditPageData
    {
        $baseHost = parse_url($baseUrl, PHP_URL_HOST);
        preg_match_all(self::QUOTED_PATH_PATTERN, $html, $pathMatches);
        $urls = self::localUrls($pathMatches[1], $baseHost);
        $urls = array_slice($urls, 0, self::MAX_URLS);

        $values = [];
        $csrfTokens = [];
        preg_match_all(self::META_CSRF_PATTERN, $html, $metaMatches);
        foreach ($metaMatches[1] as $metaToken) {
            $csrfTokens[$metaToken] = true;
        }

        preg_match_all(self::DATA_ATTRIBUTE_PATTERN, $html, $attributeMatches, PREG_SET_ORDER);
        foreach ($attributeMatches as $attributeMatch) {
            $name = self::camelCase($attributeMatch[1]);
            $value = html_entity_decode($attributeMatch[3], ENT_QUOTES | ENT_HTML5);
            self::collect($name, $value, $values, $csrfTokens, 0);
        }

        preg_match_all(self::SELECT_PATTERN, $html, $selectMatches, PREG_SET_ORDER);
        foreach ($selectMatches as $selectMatch) {
            preg_match(self::OPTION_VALUE_PATTERN, $selectMatch[2], $optionMatch);
            $optionValue = $optionMatch[1] ?? '';

            if ($optionValue === '' || count($values) >= self::MAX_VALUES) {
                continue;
            }

            $fieldName = $selectMatch[1];
            $isSegment = preg_match(self::FIELD_SEGMENT_PATTERN, $fieldName, $segmentMatch) === 1;
            $segment = $isSegment ? $segmentMatch[1] : $fieldName;
            $values[$segment] ??= $optionValue;
            $idName = $segment . 'Id';
            $values[$idName] ??= $optionValue;
        }

        foreach ($urls as $url) {
            $query = parse_url($url, PHP_URL_QUERY);
            if (!is_string($query) || $query === '') {
                continue;
            }

            parse_str($query, $parameters);
            foreach ($parameters as $parameterName => $parameterValue) {
                $isScalar = is_string($parameterValue) && $parameterValue !== '';
                $parameterKey = (string) $parameterName;

                if ($isScalar && count($values) < self::MAX_VALUES) {
                    $values[$parameterKey] ??= $parameterValue;
                }
            }
        }

        return new PageAuditPageData(
            urls: $urls,
            values: new PageAuditValues($values),
            csrfTokens: array_keys($csrfTokens)
        );
    }

    public static function jsonValues(string $json): PageAuditValues
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return new PageAuditValues;
        }

        $values = [];
        $csrfTokens = [];
        self::collect('', $data, $values, $csrfTokens, 0);

        return new PageAuditValues($values);
    }

    public static function localUrl(string $href, mixed $baseHost): ?string
    {
        $href = mb_trim($href);
        if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, '//')) {
            return null;
        }

        $lowerHref = mb_strtolower($href);
        foreach (self::SKIPPED_SCHEMES as $scheme) {
            $isSkipped = str_starts_with($lowerHref, $scheme);
            if ($isSkipped) {
                return null;
            }
        }

        $parts = parse_url($href);
        if ($parts === false) {
            return null;
        }

        $host = $parts['host'] ?? null;
        $isExternal = $host !== null && $host !== $baseHost;
        $defaultPath = $host === null ? '' : '/';
        $path = $parts['path'] ?? $defaultPath;
        $isRelative = $host === null && !str_starts_with($path, '/');

        if ($isExternal || $isRelative) {
            return null;
        }

        $query = $parts['query'] ?? null;

        return $query === null || $query === '' ? $path : $path . '?' . $query;
    }

    /**
     * @param list<string> $hrefs
     * @return list<string>
     */
    private static function localUrls(array $hrefs, mixed $baseHost): array
    {
        $links = [];
        foreach ($hrefs as $href) {
            $decoded = html_entity_decode($href, ENT_QUOTES | ENT_HTML5);
            $isAsset = preg_match(self::ASSET_PATTERN, $decoded) === 1;
            $link = $isAsset ? null : self::localUrl($decoded, $baseHost);
            if ($link !== null) {
                $links[$link] = true;
            }
        }

        return array_keys($links);
    }

    /**
     * @param array<string, string> $values
     * @param array<string, bool> $csrfTokens
     */
    private static function collect(
        string $name,
        mixed $value,
        array &$values,
        array &$csrfTokens,
        int $depth
    ): void {
        if ($depth > self::MAX_DEPTH || count($values) >= self::MAX_VALUES) {
            return;
        }

        if (is_string($value)) {
            $trimmed = mb_trim($value);
            $isJson = str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[');
            $decoded = $isJson ? json_decode($trimmed, true) : null;
            if (is_array($decoded)) {
                self::collect($name, $decoded, $values, $csrfTokens, $depth + 1);

                return;
            }
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $itemName = is_string($key) ? $key : $name;
                self::collect($itemName, $item, $values, $csrfTokens, $depth + 1);
            }

            return;
        }

        if (!is_scalar($value) || is_bool($value)) {
            return;
        }

        $stringValue = (string) $value;
        $isToken = preg_match(self::TOKEN_NAME_PATTERN, $name) === 1 && preg_match(self::TOKEN_VALUE_PATTERN, $stringValue) === 1;
        if ($isToken) {
            $csrfTokens[$stringValue] = true;

            return;
        }

        $isUsable = $name !== '' && $stringValue !== '' && mb_strlen($stringValue) <= self::MAX_VALUE_LENGTH && !str_starts_with($stringValue, '/');
        if ($isUsable) {
            $values[$name] ??= $stringValue;
        }
    }

    private static function camelCase(string $name): string
    {
        $parts = explode('-', $name);
        $camel = array_shift($parts);
        foreach ($parts as $part) {
            $camel .= ucfirst($part);
        }

        return $camel;
    }

    private static function count(string $pattern, string $html): int
    {
        $count = preg_match_all($pattern, $html);

        return $count === false ? 0 : $count;
    }
}
