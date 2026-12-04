<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Doctrine;

use Danilovl\PageAuditBundle\DTO\PageAuditConnectionParams;
use Danilovl\PageAuditBundle\Helper\PageAuditSqlHelper;
use Danilovl\PageAuditBundle\Service\{
    PageAuditCollector,
    PageAuditDatabaseRegistry
};
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use Doctrine\DBAL\DriverManager;
use RuntimeException;

class PageAuditDbalMiddlewareTest extends PageAuditKernelTestCase
{
    private const string PRODUCT_SQL = 'SELECT name FROM product WHERE id = ?';

    private const string COUNT_SQL = 'SELECT COUNT(*) FROM product';

    private PageAuditCollector $collector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->collector = $this->service(PageAuditCollector::class);
    }

    public function testInactiveCollectorRecordsNothing(): void
    {
        $connection = $this->connection();
        $connection->fetchOne(self::COUNT_SQL);
        $connection->fetchOne(self::PRODUCT_SQL, [1]);
        $this->collector->start('request', microtime(true), null, null);
        $metrics = $this->collector->finish('home', null);

        $this->assertSame(0, $metrics->queryCount);
        $this->assertSame([], $metrics->queries);
    }

    public function testActiveCollectorRecordsQueries(): void
    {
        $connection = $this->connection();
        $connection->fetchOne(self::COUNT_SQL);
        $this->collector->start('request', microtime(true), null, null);
        $connection->fetchOne(self::PRODUCT_SQL, [1]);
        $connection->fetchOne(self::PRODUCT_SQL, [2]);
        $connection->fetchOne(self::COUNT_SQL);
        $connection->executeStatement('UPDATE product SET archived = 1 WHERE id = 1');
        $metrics = $this->collector->finish('home', 'HomeController::home');

        $normalizedProductSql = PageAuditSqlHelper::normalize(self::PRODUCT_SQL);
        $queryCounts = [];
        foreach ($metrics->queries as $query) {
            $querySql = $query->sql;
            $queryCounts[$querySql] = $query->count;
        }

        $this->assertSame(4, $metrics->queryCount);
        $this->assertCount(3, $metrics->queries);
        $this->assertSame(2, $queryCounts[$normalizedProductSql]);
        $this->assertSame(1, $queryCounts[self::COUNT_SQL]);
        $this->assertGreaterThanOrEqual(0.0, $metrics->queryTimeMs);
        $this->assertSame('home', $metrics->route);
    }

    public function testQueriesAfterStopAreIgnored(): void
    {
        $connection = $this->connection();
        $this->collector->start('request', microtime(true), null, null);
        $connection->fetchOne(self::COUNT_SQL);
        $this->collector->stop();
        $connection->fetchOne(self::COUNT_SQL);
        $this->collector->start('next', microtime(true), null, null);
        $metrics = $this->collector->finish(null, null);

        $this->assertSame(0, $metrics->queryCount);
    }

    public function testSandboxParamsSwitchDatabase(): void
    {
        $this->createSandbox();
        $sandboxParams = $this->sandboxParams();
        $this->insertSandboxProduct($sandboxParams);
        $connection = $this->connection();

        $this->collector->start('request', microtime(true), $sandboxParams, self::ADMIN_EMAIL);
        $connection->close();
        $sandboxCount = $connection->fetchOne(self::COUNT_SQL);
        $connection->insert('category', ['name' => 'Sandbox category']);
        $this->collector->stop();
        $connection->close();
        $applicationCount = $connection->fetchOne(self::COUNT_SQL);
        $applicationCategoryCount = $connection->fetchOne('SELECT COUNT(*) FROM category');

        $this->assertSame(3, $this->toInt($sandboxCount));
        $this->assertSame(2, $this->toInt($applicationCount));
        $this->assertSame(2, $this->toInt($applicationCategoryCount));
        $this->assertFalse($this->collector->isSandbox());
    }

    public function testSandboxWritesStayInSandbox(): void
    {
        $this->createSandbox();
        $sandboxParams = $this->sandboxParams();
        $connection = $this->connection();

        $this->collector->start('request', microtime(true), $sandboxParams, null);
        $connection->close();
        $connection->executeStatement('DELETE FROM product');
        $this->collector->stop();
        $connection->close();

        $sandboxConnection = DriverManager::getConnection($sandboxParams->params);
        $sandboxCount = $sandboxConnection->fetchOne(self::COUNT_SQL);
        $sandboxConnection->close();
        $applicationCount = $connection->fetchOne(self::COUNT_SQL);
        $this->assertSame(0, $this->toInt($sandboxCount));
        $this->assertSame(2, $this->toInt($applicationCount));
    }

    public function testSandboxQueriesAreRecorded(): void
    {
        $this->createSandbox();
        $sandboxParams = $this->sandboxParams();
        $connection = $this->connection();

        $this->collector->start('request', microtime(true), $sandboxParams, null);
        $connection->close();
        $connection->fetchOne(self::COUNT_SQL);
        $metrics = $this->collector->finish(null, null);

        $this->assertTrue($this->collector->isSandbox());
        $this->assertSame(1, $metrics->queryCount);
    }

    private function sandboxParams(): PageAuditConnectionParams
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $copyReference = $this->copyReference();
        $target = $registry->resolve($copyReference);
        if ($target === null) {
            throw new RuntimeException('The sandbox target is not resolved.');
        }

        return $target->params;
    }

    private function insertSandboxProduct(PageAuditConnectionParams $sandboxParams): void
    {
        $sandboxConnection = DriverManager::getConnection($sandboxParams->params);
        $sandboxOnlyProduct = [
            'name' => 'Sandbox only',
            'price' => 3.0,
            'archived' => 0
        ];
        $sandboxConnection->insert('product', $sandboxOnlyProduct);
        $sandboxConnection->close();
    }
}
