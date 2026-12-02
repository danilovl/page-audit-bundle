<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditSkipReason: string
{
    case NO_PARAMETERS = 'no_parameters';
    case NO_RECORDS = 'no_records';
    case NOT_FOUND = 'not_found';
    case BAD_REQUEST = 'bad_request';
    case LIMIT = 'limit';
    case FORBIDDEN = 'forbidden';
    case ROLE = 'role';
    case ERROR = 'error';
    case CSRF = 'csrf';

    public function isRetryable(): bool
    {
        return $this === self::NO_PARAMETERS || $this === self::NO_RECORDS || $this === self::NOT_FOUND || $this === self::FORBIDDEN;
    }

    public function transKey(): string
    {
        return 'page_audit.skip.' . $this->value;
    }
}
