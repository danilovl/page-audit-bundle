<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO\Chart;

use Danilovl\PageAuditBundle\DTO\PageAuditPage;

readonly class PageAuditScatterPoint
{
    public function __construct(
        public PageAuditPage $page,
        public float $x,
        public float $y
    ) {}
}
