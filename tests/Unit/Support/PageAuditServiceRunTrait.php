<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

use Danilovl\PageAuditBundle\DTO\PageAuditRun;
use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use DateTimeImmutable;

trait PageAuditServiceRunTrait
{
    /**
     * @param array<string, string> $learnedValues
     */
    private function createRun(
        string $password = '',
        ?string $userId = null,
        array $learnedValues = []
    ): PageAuditRun {
        return new PageAuditRun(
            id: 'run',
            status: PageAuditRunStatus::RUNNING,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 10,
            createdAt: new DateTimeImmutable,
            userId: $userId,
            password: $password,
            learnedValues: $learnedValues
        );
    }
}
