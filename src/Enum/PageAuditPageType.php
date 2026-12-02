<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditPageType: string
{
    case PAGE = 'page';
    case API = 'api';

    public function transKey(): string
    {
        return 'page_audit.type.' . $this->value;
    }
}
