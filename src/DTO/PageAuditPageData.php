<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditPageData
{
    /**
     * @param list<string> $urls
     * @param list<string> $csrfTokens
     */
    public function __construct(
        public array $urls = [],
        public PageAuditValues $values = new PageAuditValues,
        public array $csrfTokens = []
    ) {}
}
