<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\Service\PageAuditUserLocator;
use Danilovl\PageAuditBundle\Tests\App\Entity\User;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use LogicException;

class PageAuditUserLocatorTest extends PageAuditKernelTestCase
{
    private PageAuditUserLocator $userLocator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->userLocator = $this->service(PageAuditUserLocator::class);
    }

    public function testUserClassIsDetected(): void
    {
        $this->assertSame(User::class, $this->userLocator->userClass());
    }

    public function testRolesSkipServiceRoles(): void
    {
        $editorUser = [
            'email' => 'editor@example.com',
            'password' => 'hash',
            'roles' => '["ROLE_USER", "ROLE_EDITOR", "ROLE_ADMIN"]'
        ];
        $this->connection()->insert('app_user', $editorUser);
        $roles = $this->userLocator->roles();

        $this->assertSame(['ROLE_ADMIN', 'ROLE_EDITOR'], $roles);
    }

    public function testResolveUserByRole(): void
    {
        $this->createSandbox();
        $run = $this->createRun('ROLE_ADMIN', null);
        $run->userClass = null;
        $run->username = '';

        $this->userLocator->resolve($run);

        $this->assertSame(User::class, $run->userClass);
        $this->assertSame(self::ADMIN_EMAIL, $run->username);
        $this->assertSame(self::ADMIN_ID, $run->userId);
        $this->assertSame(['ROLE_ADMIN'], $run->userRoles);
        $this->assertSame('ROLE_ADMIN · 1', $run->userNote);
    }

    public function testRoleUserWithMostRecordsWins(): void
    {
        $connection = $this->connection();
        $busyUser = [
            'email' => 'busy@example.com',
            'password' => 'hash',
            'roles' => '["ROLE_ADMIN"]'
        ];
        $connection->insert('app_user', $busyUser);
        $pearProduct = [
            'name' => 'Pear',
            'price' => 2.0,
            'archived' => 0,
            'owner_id' => 3
        ];
        $connection->insert('product', $pearProduct);
        $plumProduct = [
            'name' => 'Plum',
            'price' => 2.0,
            'archived' => 0,
            'owner_id' => 3
        ];
        $connection->insert('product', $plumProduct);
        $this->createSandbox();
        $run = $this->createRun('ROLE_ADMIN', null);

        $this->userLocator->resolve($run);

        $this->assertSame('busy@example.com', $run->username);
        $this->assertSame('3', $run->userId);
        $this->assertSame('ROLE_ADMIN · 2', $run->userNote);
    }

    public function testResolveUserByIdentifier(): void
    {
        $this->createSandbox();
        $run = $this->createRun(null, null);
        $run->username = self::OTHER_EMAIL;

        $this->userLocator->resolve($run);

        $this->assertSame(self::OTHER_ID, $run->userId);
        $this->assertSame([], $run->userRoles);
    }

    public function testResolveReadsSandbox(): void
    {
        $this->createSandbox();
        $run = $this->createRun(null, null);
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->update('app_user', ['email' => 'sandbox@example.com'], ['id' => 2]);
        $run->username = 'sandbox@example.com';

        $this->userLocator->resolve($run);

        $this->assertSame(self::OTHER_ID, $run->userId);
    }

    public function testUnknownUserFails(): void
    {
        $this->createSandbox();
        $run = $this->createRun(null, null);
        $run->username = 'missing@example.com';

        $this->expectException(LogicException::class);

        $this->userLocator->resolve($run);
    }

    public function testUnknownRoleFails(): void
    {
        $this->createSandbox();
        $run = $this->createRun('ROLE_MISSING', null);

        $this->expectException(LogicException::class);

        $this->userLocator->resolve($run);
    }
}
