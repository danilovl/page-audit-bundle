<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditRunPhase: string
{
    case PREPARE = 'prepare';
    case READ = 'read';
    case WRITE = 'write';
    case DELETE = 'delete';

    public function transKey(): string
    {
        return 'page_audit.phase.' . $this->value;
    }
}
