<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO\Chart;

readonly class PageAuditAxisTick
{
    public function __construct(
        public float $position,
        public string $label
    ) {}
}
