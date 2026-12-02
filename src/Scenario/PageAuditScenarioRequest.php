<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Scenario;

readonly class PageAuditScenarioRequest
{
    /**
     * @param array<string, string> $params
     * @param array<string, string> $query
     * @param array<string, string> $form
     * @param array<mixed> $json
     * @param array<string, PageAuditScenarioFile> $files
     */
    public function __construct(
        public array $params = [],
        public array $query = [],
        public array $form = [],
        public array $json = [],
        public array $files = [],
        public ?string $method = null,
        public ?string $formId = null,
        public bool $bearer = false
    ) {}
}
