<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditRunDriver: string
{
    case WORKER = 'worker';
    case PROCESS = 'process';
    case PAGE = 'page';

    public function isPage(): bool
    {
        return $this === self::PAGE;
    }

    public function transKey(): string
    {
        return 'page_audit.driver.' . $this->value;
    }

    public function helpKey(): string
    {
        return 'page_audit.driver.' . $this->value . '_help';
    }
}
