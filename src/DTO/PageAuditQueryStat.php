<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

class PageAuditQueryStat
{
    public int $count = 0;

    public float $totalMs = 0.0;

    public float $maxMs = 0.0;

    public function add(float $durationMs): void
    {
        $this->count++;
        $this->totalMs += $durationMs;
        $this->maxMs = max($this->maxMs, $durationMs);
    }
}
