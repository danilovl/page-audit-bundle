<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\PageAuditCheckStatus;

readonly class PageAuditPreflightCheck
{
    /**
     * @param array<string, string|int> $parameters
     * @param list<PageAuditSetupStep> $setupSteps
     */
    public function __construct(
        public string $key,
        public PageAuditCheckStatus $status,
        public string $messageKey,
        public string $summaryKey,
        public array $parameters = [],
        public array $setupSteps = [],
        public bool $isOptional = false
    ) {}

    public function getTitleKey(): string
    {
        return 'page_audit.preflight.' . $this->key . '_title';
    }
}
