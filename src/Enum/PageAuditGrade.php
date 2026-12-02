<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditGrade: string
{
    case GOOD = 'good';
    case WARNING = 'warning';
    case CRITICAL = 'critical';

    public function transKey(): string
    {
        return 'page_audit.grade.' . $this->value;
    }

    public function tone(): string
    {
        return match ($this) {
            self::GOOD => 'ok',
            self::WARNING => 'warn',
            self::CRITICAL => 'bad'
        };
    }

    public function weight(): int
    {
        return match ($this) {
            self::GOOD => 0,
            self::WARNING => 1,
            self::CRITICAL => 2
        };
    }
}
