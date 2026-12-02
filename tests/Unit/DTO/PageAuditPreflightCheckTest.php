<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditPreflightCheck;
use Danilovl\PageAuditBundle\Enum\PageAuditCheckStatus;
use PHPUnit\Framework\TestCase;

class PageAuditPreflightCheckTest extends TestCase
{
    public function testTitleKeyUsesCheckKey(): void
    {
        $check = new PageAuditPreflightCheck(
            key: 'database',
            status: PageAuditCheckStatus::OK,
            messageKey: 'message',
            summaryKey: 'summary'
        );

        $this->assertSame('page_audit.preflight.database_title', $check->getTitleKey());
    }
}
