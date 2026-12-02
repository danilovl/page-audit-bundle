<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Scenario;

readonly class PageAuditScenarioContext
{
    public function __construct(
        public string $route,
        public string $username,
        public ?string $userId,
        public ?string $role,
        public string $password
    ) {}
}
