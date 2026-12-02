<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditUserReference;
use PHPUnit\Framework\TestCase;

class PageAuditUserReferenceTest extends TestCase
{
    public function testKeyJoinsTableAndColumn(): void
    {
        $reference = new PageAuditUserReference(table: 'wallet', column: 'user_id');

        $this->assertSame('wallet.user_id', $reference->getKey());
    }
}
