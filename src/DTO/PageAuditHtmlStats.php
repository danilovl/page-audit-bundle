<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditHtmlStats
{
    public function __construct(
        public int $elementCount = 0,
        public int $scriptCount = 0,
        public int $styleCount = 0,
        public int $imageCount = 0
    ) {}
}
