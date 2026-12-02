<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Model;

readonly class PageAuditCrawlMessage
{
    public function __construct(public string $runId) {}
}
