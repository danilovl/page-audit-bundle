<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

class PageAuditArrayHelper
{
    /**
     * @param array<mixed> $data
     */
    public static function string(
        array $data,
        string $key,
        string $default = ''
    ): string {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /**
     * @param array<mixed> $data
     */
    public static function bool(array $data, string $key): bool
    {
        return ($data[$key] ?? false) === true;
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function array(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * @param array<mixed> $data
     * @return list<array<mixed>>
     */
    public static function rows(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        $rows = is_array($value) ? $value : [];

        $arrayRows = array_filter($rows, is_array(...));

        return array_values($arrayRows);
    }
}
