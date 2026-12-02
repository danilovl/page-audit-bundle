<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Support;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabaseChoice,
    PageAuditIsolationChoice,
    PageAuditStartRequest
};

trait PageAuditStartRequestTrait
{
    /**
     * @param list<string|null> $roles
     */
    protected function createStartRequest(
        array $roles = [null],
        ?string $copyKey = null,
        ?int $concurrency = null
    ): PageAuditStartRequest {
        $databaseChoice = new PageAuditDatabaseChoice(copyKey: $copyKey);
        $isolationChoice = new PageAuditIsolationChoice;

        return new PageAuditStartRequest(
            username: PageAuditKernelTestCase::ADMIN_EMAIL,
            baseUrl: 'http://localhost/',
            databaseChoice: $databaseChoice,
            isolationChoice: $isolationChoice,
            roles: $roles,
            concurrency: $concurrency
        );
    }
}
