<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Scenario;

readonly class PageAuditScenarioFile
{
    public function __construct(
        public string $name,
        public string $content
    ) {}
}
