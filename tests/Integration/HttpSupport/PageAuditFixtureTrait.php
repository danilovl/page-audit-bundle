<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\HttpSupport;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIssue,
    PageAuditPage,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditRunDriver,
    PageAuditRunPhase,
    PageAuditRunStatus,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Service\PageAuditRunStorage;
use Danilovl\PageAuditBundle\Tests\App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\{
    EntityManagerInterface,
    Tools\SchemaTool
};
use LogicException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

trait PageAuditFixtureTrait
{
    public const string ADMIN_EMAIL = 'admin@example.com';

    public const string USER_EMAIL = 'other@example.com';

    private const int RUN_TTL = 3_600;

    abstract protected static function getContainer(): ContainerInterface;

    protected function resetEnvironment(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($metadata);

        $connection = $entityManager->getConnection();
        $this->seed($connection);

        $cache = $this->cachePool();
        $cache->clear();
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function service(string $class): object
    {
        $service = static::getContainer()->get($class);

        if (!$service instanceof $class) {
            $message = 'Service ' . $class . ' is not available.';

            throw new LogicException($message);
        }

        return $service;
    }

    protected function cachePool(): CacheItemPoolInterface
    {
        $cachePool = static::getContainer()->get('page_audit.cache');
        if (!$cachePool instanceof CacheItemPoolInterface) {
            throw new LogicException('The page audit cache pool is not available.');
        }

        return $cachePool;
    }

    protected function findUser(string $email): User
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            throw new LogicException('The user was not seeded.');
        }

        return $user;
    }

    protected function runStorage(): PageAuditRunStorage
    {
        return $this->service(PageAuditRunStorage::class);
    }

    /**
     * @param list<PageAuditPage> $pages
     */
    protected function createRun(
        PageAuditRunStatus $status = PageAuditRunStatus::FINISHED,
        array $pages = [],
        ?string $previousRunId = null,
        PageAuditRunDriver $driver = PageAuditRunDriver::PAGE,
        ?string $transport = null
    ): PageAuditRun {
        $randomBytes = random_bytes(12);
        $isActive = $status->isActive();

        $run = new PageAuditRun(
            id: bin2hex($randomBytes),
            status: $status,
            username: self::ADMIN_EMAIL,
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 100,
            createdAt: new DateTimeImmutable('-2 minutes'),
            phase: PageAuditRunPhase::READ,
            previousRunId: $previousRunId,
            startedAt: new DateTimeImmutable('-1 minute'),
            finishedAt: $isActive ? null : new DateTimeImmutable,
            pages: $pages,
            driver: $driver,
            transport: $transport
        );

        $this->saveRun($run);

        return $run;
    }

    protected function saveRun(PageAuditRun $run): void
    {
        $storage = $this->runStorage();
        $storage->save($run, self::RUN_TTL);

        $ids = $storage->listIds();
        $isListed = in_array($run->id, $ids, true);
        if (!$isListed) {
            array_unshift($ids, $run->id);
            $storage->saveIds($ids, self::RUN_TTL);
        }
    }

    /**
     * @param list<PageAuditIssue> $issues
     */
    protected function createPage(
        int $index,
        string $url,
        string $route,
        string $method = 'GET',
        int $statusCode = 200,
        PageAuditPageType $type = PageAuditPageType::PAGE,
        PageAuditGrade $grade = PageAuditGrade::GOOD,
        float $totalMs = 100.0,
        array $issues = []
    ): PageAuditPage {
        return new PageAuditPage(
            index: $index,
            url: $url,
            route: $route,
            type: $type,
            source: PageAuditUrlSource::ROUTE,
            method: $method,
            statusCode: $statusCode,
            contentType: 'text/html',
            redirectUrl: null,
            totalMs: $totalMs,
            ttfbMs: $totalMs,
            sizeBytes: 2_048,
            gzipSizeBytes: 512,
            elementCount: 10,
            scriptCount: 1,
            styleCount: 1,
            imageCount: 0,
            hasMetrics: true,
            serverMs: $totalMs,
            bootMs: 5.0,
            controllerMs: 10.0,
            queryCount: 3,
            queryTimeMs: 1.5,
            repeatedQueryCount: 0,
            maxQueryRepeat: 1,
            slowestQueryMs: 0.5,
            memoryPeakBytes: 4_194_304,
            error: null,
            grade: $grade,
            issues: $issues
        );
    }

    /**
     * @return list<PageAuditPage>
     */
    protected function samplePages(): array
    {
        $manyQueriesIssue = new PageAuditIssue(PageAuditIssueType::MANY_QUERIES, PageAuditGrade::WARNING, '40');
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '500');

        $productListPage = $this->createPage(index: 0, url: '/products', route: 'product_list', totalMs: 120.0);
        $apiProductListPage = $this->createPage(
            index: 1,
            url: '/api/products',
            route: 'api_product_list',
            type: PageAuditPageType::API,
            grade: PageAuditGrade::WARNING,
            totalMs: 800.0,
            issues: [$manyQueriesIssue]
        );
        $productNewPage = $this->createPage(
            index: 2,
            url: '/products/new',
            route: 'product_new',
            method: 'POST',
            statusCode: 302,
            totalMs: 300.0
        );
        $brokenPage = $this->createPage(
            index: 3,
            url: '/broken',
            route: 'broken',
            statusCode: 500,
            grade: PageAuditGrade::CRITICAL,
            totalMs: 50.0,
            issues: [$statusIssue]
        );

        return [
            $productListPage,
            $apiProductListPage,
            $productNewPage,
            $brokenPage
        ];
    }

    private function seed(Connection $connection): void
    {
        $users = [
            self::ADMIN_EMAIL => '["ROLE_ADMIN"]',
            self::USER_EMAIL => '[]'
        ];

        foreach ($users as $email => $roles) {
            $user = [
                'email' => $email,
                'password' => 'not-used',
                'roles' => $roles
            ];
            $connection->insert('app_user', $user);
        }

        $connection->insert('category', ['name' => 'Food']);
        $appleProduct = [
            'name' => 'Apple',
            'price' => 1.5,
            'archived' => 0,
            'category_id' => 1,
            'owner_id' => 1
        ];
        $connection->insert('product', $appleProduct);
    }
}
