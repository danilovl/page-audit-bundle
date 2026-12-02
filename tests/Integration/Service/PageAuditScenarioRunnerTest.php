<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\Scenario\{
    PageAuditScenarioContext,
    PageAuditScenarioFile,
    PageAuditScenarioInterface,
    PageAuditScenarioRequest
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditCollector,
    PageAuditScenarioRunner
};
use Danilovl\PageAuditBundle\Tests\App\PageAudit\ProductCreatePageAuditScenario;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use RuntimeException;

class PageAuditScenarioRunnerTest extends PageAuditKernelTestCase
{
    private PageAuditScenarioRunner $scenarioRunner;

    private PageAuditCollector $collector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSandbox();
        $this->scenarioRunner = $this->service(PageAuditScenarioRunner::class);
        $this->collector = $this->service(PageAuditCollector::class);
    }

    public function testCreateRunsAgainstSandbox(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->insert('category', ['name' => 'Sandbox category']);
        $scenario = $this->service(ProductCreatePageAuditScenario::class);

        $result = $this->scenarioRunner->run($scenario, $run);
        $applicationCategoryCount = $this->connection()->fetchOne('SELECT COUNT(*) FROM category');

        $this->assertNotNull($result);
        $this->assertSame(3, $result->json['categoryId']);
        $this->assertSame(2, $this->toInt($applicationCategoryCount));
        $this->assertFalse($this->collector->isActive());
    }

    public function testContextDescribesRun(): void
    {
        $run = $this->createRun('ROLE_ADMIN');
        $run->password = 'Pa-secret';
        $scenario = $this->createScenario(static function (
            PageAuditScenarioContext $context
        ): PageAuditScenarioRequest {
            $query = [
                'route' => $context->route,
                'username' => $context->username,
                'userId' => (string) $context->userId,
                'role' => (string) $context->role,
                'password' => $context->password
            ];

            return new PageAuditScenarioRequest(query: $query, method: 'patch', bearer: true);
        });

        $result = $this->scenarioRunner->run($scenario, $run);

        $expectedQuery = [
            'route' => 'custom_route',
            'username' => self::ADMIN_EMAIL,
            'userId' => self::ADMIN_ID,
            'role' => 'ROLE_ADMIN',
            'password' => 'Pa-secret'
        ];
        $this->assertNotNull($result);
        $this->assertSame('custom_route', $result->route);
        $this->assertSame($expectedQuery, $result->query);
        $this->assertSame('PATCH', $result->method);
        $this->assertTrue($result->isBearer);
    }

    public function testScenarioFilesAreWritten(): void
    {
        $run = $this->createRun();
        $scenario = $this->createScenario(static function (): PageAuditScenarioRequest {
            $file = new PageAuditScenarioFile('import.csv', "name\nApple\n");

            return new PageAuditScenarioRequest(files: ['upload' => $file]);
        });

        $result = $this->scenarioRunner->run($scenario, $run);

        $this->assertNotNull($result);
        $path = $result->files['upload'];
        $this->assertFileExists($path);
        $this->assertStringEndsWith('import.csv', $path);
        $this->assertStringEqualsFile($path, "name\nApple\n");
        unlink($path);
    }

    public function testFailingScenarioReturnsNull(): void
    {
        $run = $this->createRun();
        $scenario = $this->createScenario(static function (): PageAuditScenarioRequest {
            throw new RuntimeException('Scenario failed.');
        });

        $result = $this->scenarioRunner->run($scenario, $run);
        $applicationCount = $this->connection()->fetchOne('SELECT COUNT(*) FROM product');

        $this->assertNull($result);
        $this->assertFalse($this->collector->isActive());
        $this->assertSame(2, $this->toInt($applicationCount));
    }

    public function testRunWithoutDatabaseIsSkipped(): void
    {
        $run = $this->createRun();
        $run->databaseReference = null;
        $scenario = $this->service(ProductCreatePageAuditScenario::class);

        $result = $this->scenarioRunner->run($scenario, $run);

        $this->assertNull($result);
    }

    public function testActiveCollectorSkipsScenario(): void
    {
        $run = $this->createRun();
        $scenario = $this->service(ProductCreatePageAuditScenario::class);
        $this->collector->start('request', microtime(true), null, null);

        $result = $this->scenarioRunner->run($scenario, $run);

        $this->assertNull($result);
        $this->assertTrue($this->collector->isActive());
    }

    /**
     * @param callable(PageAuditScenarioContext): ?PageAuditScenarioRequest $factory
     */
    private function createScenario(callable $factory): PageAuditScenarioInterface
    {
        return new readonly class($factory) implements PageAuditScenarioInterface {
            /**
             * @var callable(PageAuditScenarioContext): ?PageAuditScenarioRequest
             */
            private mixed $factory;

            /**
             * @param callable(PageAuditScenarioContext): ?PageAuditScenarioRequest $factory
             */
            public function __construct(callable $factory)
            {
                $this->factory = $factory;
            }

            public function getRoute(): string
            {
                return 'custom_route';
            }

            public function create(PageAuditScenarioContext $context): ?PageAuditScenarioRequest
            {
                return ($this->factory)($context);
            }
        };
    }
}
