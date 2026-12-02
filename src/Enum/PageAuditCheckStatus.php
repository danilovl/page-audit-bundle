<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditCheckStatus: string
{
    case OK = 'ok';
    case WARNING = 'warning';
    case ERROR = 'error';
    case INFO = 'info';

    public function tone(): string
    {
        return match ($this) {
            self::OK => 'ok',
            self::WARNING => 'warn',
            self::ERROR => 'bad',
            self::INFO => 'muted'
        };
    }
}
