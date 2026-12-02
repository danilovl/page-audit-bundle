<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditRunMode: string
{
    case READ = 'read';
    case SIMULATION = 'simulation';

    public function transKey(): string
    {
        return 'page_audit.mode.' . $this->value;
    }

    public function isSimulation(): bool
    {
        return $this === self::SIMULATION;
    }
}
