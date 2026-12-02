<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditRoleUser;
use PHPUnit\Framework\TestCase;

class PageAuditRoleUserTest extends TestCase
{
    public function testNoteJoinsRoleAndScore(): void
    {
        $user = new PageAuditRoleUser(
            id: '1',
            username: 'admin',
            role: 'ROLE_ADMIN',
            score: 12
        );

        $this->assertSame('ROLE_ADMIN · 12', $user->note());
    }
}
