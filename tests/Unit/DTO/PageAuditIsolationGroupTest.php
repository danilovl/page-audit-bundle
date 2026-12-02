<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationGroup;
use PHPUnit\Framework\TestCase;

class PageAuditIsolationGroupTest extends TestCase
{
    public function testTranslationKeys(): void
    {
        $group = new PageAuditIsolationGroup(key: 'copied', components: []);

        $this->assertSame('page_audit.isolation_group.copied', $group->getTitleKey());
        $this->assertSame('page_audit.isolation_group_help.copied', $group->getHelpKey());
    }
}
