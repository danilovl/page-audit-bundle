<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditTimingSegment
{
    public function __construct(
        public string $labelKey,
        public string $tone,
        public float $milliseconds,
        public float $percent
    ) {}
}
