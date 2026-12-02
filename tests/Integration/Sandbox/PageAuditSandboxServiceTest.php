<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Sandbox;

use Danilovl\PageAuditBundle\DTO\PageAuditDatabaseTarget;
use Danilovl\PageAuditBundle\Service\{
    PageAuditDatabaseRegistry,
    PageAuditSandboxService
};
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use LogicException;
use RuntimeException;

class PageAuditSandboxServiceTest extends PageAuditKernelTestCase
{
    private PageAuditSandboxService $sandboxService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandboxService = $this->service(PageAuditSandboxService::class);
    }

    public function testCreateCopiesDatabase(): void
    {
        $target = $this->target();

        $this->sandboxService->create($target);
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxService->getConnection($run);
        $names = $sandboxConnection->fetchFirstColumn('SELECT name FROM product ORDER BY id');

        $this->assertFileExists($this->sandboxPath());
        $this->assertSame(['Apple', 'Water'], $names);
    }

    public function testSandboxChangesStayInSandbox(): void
    {
        $this->sandboxService->create($this->target());
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxService->getConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');
        $sandboxCount = $sandboxConnection->fetchOne('SELECT COUNT(*) FROM product');
        $applicationCount = $this->connection()->fetchOne('SELECT COUNT(*) FROM product');

        $this->assertSame(0, $this->toInt($sandboxCount));
        $this->assertSame(2, $this->toInt($applicationCount));
    }

    public function testCreateResetsSandbox(): void
    {
        $target = $this->target();
        $this->sandboxService->create($target);
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxService->getConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');

        $this->sandboxService->create($target);
        $newSandboxConnection = $this->sandboxService->getConnection($run);
        $sandboxCount = $newSandboxConnection->fetchOne('SELECT COUNT(*) FROM product');

        $this->assertSame(2, $this->toInt($sandboxCount));
    }

    public function testSandboxSameAsSourceFails(): void
    {
        $target = $this->target();
        $sameTarget = new PageAuditDatabaseTarget(
            reference: $target->reference,
            name: $target->sourceName,
            params: $target->sourceParams,
            isCopy: true,
            sourceName: $target->sourceName,
            sourceParams: $target->sourceParams
        );

        $this->expectException(LogicException::class);

        $this->sandboxService->create($sameTarget);
    }

    public function testRunWithoutReferenceUsesApplication(): void
    {
        $run = $this->createRun();
        $run->databaseReference = null;
        $connection = $this->sandboxService->getConnection($run);

        $this->assertSame($this->connection(), $connection);
    }

    public function testConnectionIsReusedForReference(): void
    {
        $this->createSandbox();
        $run = $this->createRun();
        $firstConnection = $this->sandboxService->getConnection($run);
        $secondConnection = $this->sandboxService->getConnection($run);
        $params = $firstConnection->getParams();

        $this->assertSame($firstConnection, $secondConnection);
        $this->assertNotSame($this->connection(), $firstConnection);
        $this->assertSame($this->sandboxPath(), $params['path'] ?? null);
    }

    public function testUnknownReferenceFails(): void
    {
        $run = $this->createRun();
        $run->databaseReference = 'copy:missing';

        $this->expectException(LogicException::class);

        $this->sandboxService->getConnection($run);
    }

    public function testUpdatePasswordInSandbox(): void
    {
        $this->createSandbox();
        $run = $this->createRun();

        $this->sandboxService->updatePassword(
            run: $run,
            table: 'app_user',
            column: 'password',
            idColumn: 'id',
            id: self::ADMIN_ID,
            hash: 'new-hash'
        );
        $sandboxConnection = $this->sandboxService->getConnection($run);
        $sandboxPassword = $sandboxConnection->fetchOne('SELECT password FROM app_user WHERE id = 1');
        $applicationPassword = $this->connection()->fetchOne('SELECT password FROM app_user WHERE id = 1');

        $this->assertSame('new-hash', $sandboxPassword);
        $this->assertSame('hash', $applicationPassword);
    }

    public function testStatusOfApplicationDatabase(): void
    {
        $statuses = $this->sandboxService->statuses();
        $status = $statuses[0];

        $this->assertCount(1, $statuses);
        $this->assertTrue($status->isConnected);
        $this->assertTrue($status->isSupported);
        $this->assertTrue($status->canCreate);
        $this->assertNull($status->error);
        $this->assertSame('SQLitePlatform', $status->platform);
        $this->assertTrue($status->canCopy());
        $this->assertFalse($status->canUseExisting());
    }

    public function testExistingOptionsOfferSandbox(): void
    {
        $this->createSandbox();
        $statuses = $this->sandboxService->statuses();
        $options = $this->sandboxService->existingOptions($statuses);
        $option = $options[0];

        $this->assertCount(1, $options);
        $this->assertSame($this->copyReference(), $option->reference);
        $this->assertSame($this->sandboxPath(), $option->name);
        $this->assertNull($option->error);
    }

    public function testMissingSandboxIsNotOffered(): void
    {
        $statuses = $this->sandboxService->statuses();
        $options = $this->sandboxService->existingOptions($statuses);

        $this->assertSame([], $options);
        $this->assertFalse($statuses[0]->isSandboxConnected);
        $this->assertFileDoesNotExist($this->sandboxPath());
    }

    private function target(): PageAuditDatabaseTarget
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $copyReference = $this->copyReference();
        $target = $registry->resolve($copyReference);
        if ($target === null) {
            throw new RuntimeException('The sandbox target is not resolved.');
        }

        return $target;
    }
}
