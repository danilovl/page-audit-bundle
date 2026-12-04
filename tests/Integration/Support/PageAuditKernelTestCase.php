<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Support;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabase,
    PageAuditRun,
    PageAuditSettings,
    PageAuditSimulationSettings
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunMode,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditCollector,
    PageAuditSandboxService
};
use Danilovl\PageAuditBundle\Tests\App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class PageAuditKernelTestCase extends KernelTestCase
{
    public const string ADMIN_EMAIL = 'admin@example.com';

    protected const string OTHER_EMAIL = 'other@example.com';

    protected const string ADMIN_ID = '1';

    protected const string OTHER_ID = '2';

    protected const string BASE_URL = 'http://localhost';

    private const array SIDE_FILE_SUFFIXES = ['', '-wal', '-shm', '-journal'];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->resetDatabase();
        $this->seed();
        $this->clearCache();
        $this->removeSandboxFile();
    }

    protected function tearDown(): void
    {
        $collector = $this->service(PageAuditCollector::class);
        $collector->stop();
        $this->connection()->close();
        $this->removeSandboxFile();
        parent::tearDown();
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function service(string $class): object
    {
        $service = self::getContainer()->get($class);

        if (!$service instanceof $class) {
            throw new RuntimeException($class);
        }

        return $service;
    }

    protected function toInt(mixed $value): int
    {
        if (!is_numeric($value)) {
            throw new RuntimeException('The value is not numeric.');
        }

        return (int) $value;
    }

    protected function connection(): Connection
    {
        return $this->service(Connection::class);
    }

    protected function entityManager(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    protected function databasePath(): string
    {
        $params = $this->connection()->getParams();
        $path = $params['path'] ?? null;
        if (!is_string($path)) {
            throw new RuntimeException('The test database is not a SQLite file.');
        }

        return $path;
    }

    protected function sandboxPath(): string
    {
        $path = $this->databasePath();

        return mb_substr($path, 0, -3) . '_page_audit.db';
    }

    protected function copyReference(): string
    {
        $path = $this->databasePath();

        return PageAuditDatabase::COPY_PREFIX . $path;
    }

    protected function createSandbox(): void
    {
        $this->connection()->close();
        $isCopied = copy($this->databasePath(), $this->sandboxPath());
        if (!$isCopied) {
            throw new RuntimeException('The sandbox database was not created.');
        }
    }

    protected function createRun(
        ?string $role = null,
        ?string $userId = self::ADMIN_ID,
        PageAuditRunStatus $status = PageAuditRunStatus::QUEUED
    ): PageAuditRun {
        $createdAt = new DateTimeImmutable;
        $databaseReference = $this->copyReference();

        return new PageAuditRun(
            id: bin2hex(random_bytes(12)),
            status: $status,
            username: self::ADMIN_EMAIL,
            baseUrl: self::BASE_URL,
            environment: 'test',
            maxPages: 100,
            createdAt: $createdAt,
            mode: PageAuditRunMode::SIMULATION,
            sandboxDatabase: $this->sandboxPath(),
            databaseReference: $databaseReference,
            userId: $userId,
            userClass: User::class,
            role: $role
        );
    }

    /**
     * @param list<PageAuditDatabase> $databases
     */
    protected function settingsWithDatabases(array $databases, ?string $databasePattern = null): PageAuditSettings
    {
        $settings = $this->service(PageAuditSettings::class);
        $simulation = $settings->simulation;
        $customSimulation = new PageAuditSimulationSettings(
            databases: $databases,
            databasePattern: $databasePattern,
            openApiSources: $simulation->openApiSources,
            guessAttempts: $simulation->guessAttempts,
            fixAttempts: $simulation->fixAttempts,
            skipRoutes: $simulation->skipRoutes,
            deleteRoutes: $simulation->deleteRoutes,
            sandboxSuffix: $simulation->sandboxSuffix
        );

        return new PageAuditSettings(
            baseUrl: $settings->baseUrl,
            role: $settings->role,
            transport: $settings->transport,
            maxPages: $settings->maxPages,
            maxUrlsPerRoute: $settings->maxUrlsPerRoute,
            batchSeconds: $settings->batchSeconds,
            requestTimeout: $settings->requestTimeout,
            historyLimit: $settings->historyLimit,
            ttlSeconds: $settings->ttlSeconds,
            refreshSeconds: $settings->refreshSeconds,
            stalledSeconds: $settings->stalledSeconds,
            concurrency: $settings->concurrency,
            isExternalHttpBlocked: $settings->isExternalHttpBlocked,
            skipRoutes: $settings->skipRoutes,
            sandboxRequestAttributes: $settings->sandboxRequestAttributes,
            thresholds: $settings->thresholds,
            simulation: $customSimulation,
            isolation: $settings->isolation,
            heuristics: $settings->heuristics,
            consolePath: $settings->consolePath
        );
    }

    protected function sandboxConnection(PageAuditRun $run): Connection
    {
        $sandboxService = $this->service(PageAuditSandboxService::class);

        return $sandboxService->getConnection($run);
    }

    private function resetDatabase(): void
    {
        $directory = dirname($this->databasePath());
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        $entityManager = $this->entityManager();
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($metadata);
    }

    private function seed(): void
    {
        $connection = $this->connection();
        $adminUser = [
            'email' => self::ADMIN_EMAIL,
            'password' => 'hash',
            'roles' => '["ROLE_ADMIN"]'
        ];
        $connection->insert('app_user', $adminUser);
        $otherUser = [
            'email' => self::OTHER_EMAIL,
            'password' => 'hash',
            'roles' => '[]'
        ];
        $connection->insert('app_user', $otherUser);
        $connection->insert('category', ['name' => 'Food']);
        $connection->insert('category', ['name' => 'Drinks']);
        $appleProduct = [
            'name' => 'Apple',
            'price' => 1.5,
            'archived' => 0,
            'category_id' => 1,
            'owner_id' => 1
        ];
        $connection->insert('product', $appleProduct);
        $waterProduct = [
            'name' => 'Water',
            'price' => 0.8,
            'archived' => 0,
            'category_id' => 2,
            'owner_id' => 2
        ];
        $connection->insert('product', $waterProduct);
    }

    private function clearCache(): void
    {
        $cachePool = self::getContainer()->get('cache.app');
        if ($cachePool instanceof CacheItemPoolInterface) {
            $cachePool->clear();
        }
    }

    private function removeSandboxFile(): void
    {
        $sandboxPath = $this->sandboxPath();
        foreach (self::SIDE_FILE_SUFFIXES as $suffix) {
            $file = $sandboxPath . $suffix;
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}
