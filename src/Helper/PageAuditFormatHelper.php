<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

class PageAuditFormatHelper
{
    private const array BYTE_UNITS = ['B', 'KB', 'MB', 'GB'];

    private const int BYTE_STEP = 1_024;

    private const int PRECISE_MILLISECONDS = 10;

    public static function milliseconds(int|float $value): string
    {
        $decimals = $value < self::PRECISE_MILLISECONDS ? 1 : 0;
        $formatted = number_format($value, $decimals, '.', ' ');

        return $formatted . ' ms';
    }

    public static function bytes(int|float $value): string
    {
        $unitIndex = 0;
        $size = (float) $value;
        $lastUnitIndex = count(self::BYTE_UNITS) - 1;
        while ($size >= self::BYTE_STEP && $unitIndex < $lastUnitIndex) {
            $size /= self::BYTE_STEP;
            $unitIndex++;
        }

        $decimals = $unitIndex === 0 ? 0 : 1;
        $formatted = number_format($size, $decimals, '.', ' ');

        return $formatted . ' ' . self::BYTE_UNITS[$unitIndex];
    }

    public static function number(int|float $value): string
    {
        return number_format($value, 0, '.', ' ');
    }

    public static function times(int|float $value): string
    {
        $formatted = number_format($value, 0, '.', ' ');

        return $formatted . '×';
    }
}
