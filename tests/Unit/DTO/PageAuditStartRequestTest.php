<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabaseChoice,
    PageAuditIsolationChoice,
    PageAuditStartRequest
};
use Danilovl\PageAuditBundle\Enum\PageAuditRunDriver;
use PHPUnit\Framework\TestCase;

class PageAuditStartRequestTest extends TestCase
{
    public function testWithDriverKeepsOtherFields(): void
    {
        $databaseChoice = new PageAuditDatabaseChoice(copyKey: 'main');
        $isolationChoice = new PageAuditIsolationChoice(mode: 'manual');
        $request = new PageAuditStartRequest(
            username: 'admin',
            baseUrl: 'http://localhost',
            databaseChoice: $databaseChoice,
            isolationChoice: $isolationChoice,
            roles: ['ROLE_ADMIN', null],
            maxPages: 100,
            concurrency: 4
        );

        $changed = $request->withDriver(PageAuditRunDriver::WORKER, 'async');

        $this->assertNotSame($request, $changed);
        $this->assertSame(PageAuditRunDriver::WORKER, $changed->driver);
        $this->assertSame('async', $changed->transport);
        $this->assertSame('admin', $changed->username);
        $this->assertSame('http://localhost', $changed->baseUrl);
        $this->assertSame($databaseChoice, $changed->databaseChoice);
        $this->assertSame($isolationChoice, $changed->isolationChoice);
        $this->assertSame(['ROLE_ADMIN', null], $changed->roles);
        $this->assertSame(100, $changed->maxPages);
        $this->assertSame(4, $changed->concurrency);
        $this->assertSame(PageAuditRunDriver::PAGE, $request->driver);
        $this->assertNull($request->transport);
    }
}
