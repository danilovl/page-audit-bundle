<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditTimingRow
{
    public function __construct(
        public string $labelKey,
        public string $helpKey,
        public string $tone,
        public float $startMs,
        public float $milliseconds,
        public float $offsetPercent,
        public float $percent
    ) {}
}
