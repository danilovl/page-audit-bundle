<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditRouteMatch
{
    public function __construct(
        public string $url,
        public string $route,
        public PageAuditValues $parameters
    ) {}
}
