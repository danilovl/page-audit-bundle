<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Sandbox;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditConnectionParams,
    PageAuditDatabase,
    PageAuditDatabaseTarget
};
use Danilovl\PageAuditBundle\Service\PageAuditDatabaseRegistry;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class PageAuditDatabaseRegistryTest extends PageAuditKernelTestCase
{
    public function testDefaultIsApplicationDatabase(): void
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $databases = $registry->all();
        $database = $databases[0];

        $this->assertCount(1, $databases);
        $this->assertSame($this->databasePath(), $database->key);
        $this->assertSame($this->databasePath(), $database->name);
        $this->assertSame($this->sandboxPath(), $database->sandboxName);
        $this->assertNull($database->url);
        $this->assertTrue($database->isCopySource);
        $this->assertFalse($database->isExisting);
        $this->assertFalse($registry->isDiscoveryEnabled());
    }

    public function testFindByKey(): void
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $databasePath = $this->databasePath();
        $database = $registry->find($databasePath);

        $this->assertNotNull($database);
        $this->assertSame($databasePath, $database->name);
        $this->assertNull($registry->find('missing'));
    }

    public function testResolveCopyReference(): void
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $copyReference = $this->copyReference();
        $target = $registry->resolve($copyReference);

        $this->assertNotNull($target);
        $this->assertSame($copyReference, $target->reference);
        $this->assertTrue($target->isCopy);
        $this->assertSame($this->sandboxPath(), $target->name);
        $this->assertSame($this->databasePath(), $target->sourceName);
        $this->assertSame($this->sandboxPath(), $target->params->getDatabase());
        $this->assertSame($this->databasePath(), $target->sourceParams->getDatabase());
        $this->assertSame('pdo_sqlite', $target->params->getDriver());
        $this->assertTrue($target->params->isFileDatabase());
        $this->assertTrue($registry->isApplicationDriver($target));
    }

    #[DataProvider('provideInvalidReferenceIsRejectedCases')]
    public function testInvalidReferenceIsRejected(string $reference): void
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $databasePath = $this->databasePath();
        $reference = str_replace('{path}', $databasePath, $reference);

        $this->assertNull($registry->resolve($reference));
    }

    public function testOtherDriverIsNotApplication(): void
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $paramsData = [
            'driver' => 'pdo_mysql',
            'dbname' => 'shop_test'
        ];
        $params = new PageAuditConnectionParams($paramsData);
        $target = new PageAuditDatabaseTarget(
            reference: 'db:shop_test',
            name: 'shop_test',
            params: $params,
            isCopy: false,
            sourceName: 'shop_test',
            sourceParams: $params
        );

        $this->assertFalse($registry->isApplicationDriver($target));
    }

    public function testConfiguredDatabaseUrlIsParsed(): void
    {
        $database = new PageAuditDatabase(
            key: 'shop',
            name: 'shop_test',
            url: 'mysql://user:secret@db.example:3307/shop_test',
            isCopySource: true,
            sandboxName: 'shop_test_page_audit',
            isExisting: true,
            elasticsearchPrefix: 'es_'
        );
        $registry = $this->createRegistry([$database], '~test~');

        $copyTarget = $registry->resolve('copy:shop');
        $existingTarget = $registry->resolve('db:shop');

        $this->assertNotNull($copyTarget);
        $this->assertSame('shop_test_page_audit', $copyTarget->name);
        $this->assertSame('shop_test_page_audit', $copyTarget->params->getDatabase());
        $this->assertSame('shop_test', $copyTarget->sourceParams->getDatabase());
        $this->assertSame('pdo_mysql', $copyTarget->params->getDriver());
        $this->assertSame('db.example', $copyTarget->params->params['host'] ?? null);
        $this->assertSame('es_', $copyTarget->elasticsearchPrefix);
        $this->assertFalse($registry->isApplicationDriver($copyTarget));
        $this->assertNotNull($existingTarget);
        $this->assertFalse($existingTarget->isCopy);
        $this->assertSame('shop_test', $existingTarget->name);
    }

    public function testPatternRejectsDatabase(): void
    {
        $database = new PageAuditDatabase(
            key: 'production',
            name: 'shop',
            url: null,
            isCopySource: true,
            sandboxName: 'shop_page_audit',
            isExisting: true
        );
        $registry = $this->createRegistry([$database], '~test~');

        $this->assertNull($registry->resolve('copy:production'));
        $this->assertNull($registry->resolve('db:production'));
    }

    public function testCopyNeedsCopySource(): void
    {
        $database = new PageAuditDatabase(
            key: 'fixed',
            name: 'fixed_test',
            url: null,
            isCopySource: false,
            sandboxName: 'fixed_test_page_audit',
            isExisting: true
        );
        $registry = $this->createRegistry([$database], null);

        $this->assertNull($registry->resolve('copy:fixed'));
        $this->assertNotNull($registry->resolve('db:fixed'));
    }

    public function testDiscoveredDatabaseByPattern(): void
    {
        $registry = $this->createRegistry([], '~_test$~');
        $target = $registry->resolve('db:/tmp/report_test');

        $this->assertTrue($registry->isDiscoveryEnabled());
        $this->assertNotNull($target);
        $this->assertFalse($target->isCopy);
        $this->assertSame('/tmp/report_test', $target->name);
        $this->assertSame('/tmp/report_test', $target->params->getDatabase());
        $this->assertNull($registry->resolve('db:/tmp/report'));
    }

    public static function provideInvalidReferenceIsRejectedCases(): Generator
    {
        yield 'no prefix' => ['{path}'];
        yield 'unknown copy' => ['copy:missing'];
        yield 'not existing database' => ['db:{path}'];
        yield 'unknown database' => ['db:missing'];
        yield 'empty copy' => ['copy:'];
    }

    /**
     * @param list<PageAuditDatabase> $databases
     */
    private function createRegistry(array $databases, ?string $databasePattern): PageAuditDatabaseRegistry
    {
        $settings = $this->settingsWithDatabases($databases, $databasePattern);
        $connection = $this->connection();

        return new PageAuditDatabaseRegistry($settings, $connection);
    }
}
