<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditUrlSource: string
{
    case ROUTE = 'route';
    case LINK = 'link';
    case GUESS = 'guess';
    case DATABASE = 'database';
    case FORM = 'form';
    case OPENAPI = 'openapi';
    case EMPTY_BODY = 'empty_body';
    case SCENARIO = 'scenario';
    case CODE = 'code';

    public function transKey(): string
    {
        return 'page_audit.source.' . $this->value;
    }

    public function isGuessed(): bool
    {
        return $this === self::GUESS || $this === self::DATABASE;
    }
}
