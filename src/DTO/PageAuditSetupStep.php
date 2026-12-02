<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditSetupStep
{
    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(
        public string $textKey,
        public array $parameters = [],
        public ?string $snippet = null
    ) {}
}
