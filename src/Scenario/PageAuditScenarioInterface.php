<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Scenario;

interface PageAuditScenarioInterface
{
    public const string TAG = 'page_audit.scenario';

    public function getRoute(): string;

    public function create(PageAuditScenarioContext $context): ?PageAuditScenarioRequest;
}
