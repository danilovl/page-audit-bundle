<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditQuery
{
    public function __construct(
        public string $sql,
        public int $count,
        public float $totalMs,
        public float $maxMs
    ) {}
}
