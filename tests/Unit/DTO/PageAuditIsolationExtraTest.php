<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationExtra;
use PHPUnit\Framework\TestCase;

class PageAuditIsolationExtraTest extends TestCase
{
    public function testLabelKeyUsesOption(): void
    {
        $extra = new PageAuditIsolationExtra(option: 'mailer_dsn', mode: 'dsn');

        $this->assertSame('page_audit.isolation_extra.mailer_dsn', $extra->getLabelKey());
    }
}
