<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditPreflight,
    PageAuditPreflightCheck
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditCheckStatus,
    PageAuditRunDriver
};
use PHPUnit\Framework\TestCase;

class PageAuditPreflightTest extends TestCase
{
    public function testCanStartWithoutErrors(): void
    {
        $okCheck = $this->createCheck(PageAuditCheckStatus::OK);
        $warningCheck = $this->createCheck(PageAuditCheckStatus::WARNING);
        $infoCheck = $this->createCheck(PageAuditCheckStatus::INFO);
        $preflight = new PageAuditPreflight(
            checks: [
                $okCheck,
                $warningCheck,
                $infoCheck
            ],
            driver: PageAuditRunDriver::PAGE
        );

        $this->assertTrue($preflight->canStart());
    }

    public function testErrorBlocksStart(): void
    {
        $okCheck = $this->createCheck(PageAuditCheckStatus::OK);
        $errorCheck = $this->createCheck(PageAuditCheckStatus::ERROR);
        $preflight = new PageAuditPreflight(
            checks: [
                $okCheck,
                $errorCheck
            ],
            driver: PageAuditRunDriver::WORKER
        );

        $this->assertFalse($preflight->canStart());
    }

    public function testCanStartWithoutChecks(): void
    {
        $preflight = new PageAuditPreflight(checks: [], driver: PageAuditRunDriver::PAGE);

        $this->assertTrue($preflight->canStart());
    }

    private function createCheck(PageAuditCheckStatus $status): PageAuditPreflightCheck
    {
        return new PageAuditPreflightCheck(
            key: 'database',
            status: $status,
            messageKey: 'message',
            summaryKey: 'summary'
        );
    }
}
