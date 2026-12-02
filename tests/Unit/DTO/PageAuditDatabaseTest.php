<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditDatabase;
use PHPUnit\Framework\TestCase;

class PageAuditDatabaseTest extends TestCase
{
    public function testReferencesUseKey(): void
    {
        $database = new PageAuditDatabase(
            key: 'main',
            name: 'app_test',
            url: null,
            isCopySource: true,
            sandboxName: 'app_test_page_audit',
            isExisting: false
        );

        $this->assertSame('copy:main', $database->getCopyReference());
        $this->assertSame('db:main', $database->getDatabaseReference());
    }
}
