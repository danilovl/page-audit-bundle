<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditRunStatus: string
{
    case QUEUED = 'queued';
    case RUNNING = 'running';
    case FINISHED = 'finished';
    case CANCELLED = 'cancelled';
    case FAILED = 'failed';

    public function transKey(): string
    {
        return 'page_audit.status.' . $this->value;
    }

    public function tone(): string
    {
        return match ($this) {
            self::QUEUED, self::RUNNING => 'run',
            self::FINISHED => 'ok',
            self::CANCELLED => 'muted',
            self::FAILED => 'bad'
        };
    }

    public function isActive(): bool
    {
        return $this === self::QUEUED || $this === self::RUNNING;
    }
}
