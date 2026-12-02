<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditStatusClass: string
{
    case SUCCESS = '2xx';
    case REDIRECT = '3xx';
    case CLIENT_ERROR = '4xx';
    case SERVER_ERROR = '5xx';
    case FAILED = 'failed';

    public function transKey(): string
    {
        return 'page_audit.status_class.' . $this->value;
    }

    public function matches(int $statusCode): bool
    {
        return match ($this) {
            self::SUCCESS => $statusCode >= 200 && $statusCode < 300,
            self::REDIRECT => $statusCode >= 300 && $statusCode < 400,
            self::CLIENT_ERROR => $statusCode >= 400 && $statusCode < 500,
            self::SERVER_ERROR => $statusCode >= 500,
            self::FAILED => $statusCode === 0
        };
    }
}
