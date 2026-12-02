<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

class PageAuditDatabaseHelper
{
    private const string PATH_PARAMETER = 'path';

    private const string NAME_PARAMETER = 'dbname';

    private const string FILE_NAME_PATTERN = '~^(.*/[^/]+?)(\.[A-Za-z0-9]+)$~';

    /**
     * @param array<string, mixed> $params
     */
    public static function database(array $params): ?string
    {
        $key = self::key($params);
        $database = $params[$key] ?? null;

        return is_string($database) && $database !== '' ? $database : null;
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function isFileDatabase(array $params): bool
    {
        $driver = $params['driver'] ?? '';

        return isset($params[self::PATH_PARAMETER]) || (is_string($driver) && str_contains($driver, 'sqlite'));
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function key(array $params): string
    {
        $isFileDatabase = self::isFileDatabase($params);

        return $isFileDatabase ? self::PATH_PARAMETER : self::NAME_PARAMETER;
    }

    public static function sandboxName(string $name, string $suffix): string
    {
        $isFile = preg_match(self::FILE_NAME_PATTERN, $name, $matches) === 1;

        return $isFile ? $matches[1] . $suffix . $matches[2] : $name . $suffix;
    }
}
