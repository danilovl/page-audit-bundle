<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditPage,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunStatus,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Tests\App\PageAudit\ProductCreatePageAuditScenario;
use Danilovl\PageAuditBundle\Tests\App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class PageAuditRunTest extends TestCase
{
    private const string APP_DIRECTORY = __DIR__ . '/../Functional/App';

    private const string ADMIN_EMAIL = 'admin@example.com';

    private const int TIMEOUT_SECONDS = 600;

    private ?Process $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
        $this->server = null;
    }

    /**
     * @param array<string, int> $expectedStatuses
     * @param list<string> $expectedSkipped
     */
    #[DataProvider('provideAuditOpensEveryRouteCases')]
    public function testAuditOpensEveryRoute(
        string $environment,
        array $expectedStatuses,
        array $expectedSkipped
    ): void {
        $this->prepareApplication($environment);
        $baseUrl = $this->startServer($environment);
        $consoleArguments = [
            'page-audit:run',
            '--user=' . self::ADMIN_EMAIL,
            '--base-url=' . $baseUrl
        ];
        $this->runConsole($environment, $consoleArguments);

        $_SERVER['SHELL_VERBOSITY'] = -1;
        $kernel = new Kernel($environment, true);
        $kernel->boot();
        $run = $this->lastRun($kernel);
        $this->assertSame(PageAuditRunStatus::FINISHED, $run->status);
        $this->assertNull($run->error);

        $statuses = [];
        foreach ($run->pages as $page) {
            $key = $page->method . ' ' . $page->route;
            $statuses[$key][] = $page->statusCode;
        }

        foreach ($expectedStatuses as $key => $expectedStatus) {
            $routeStatuses = $statuses[$key] ?? [];
            $this->assertContains($expectedStatus, $routeStatuses, $key);
        }

        $scenarioPages = array_filter(
            $run->pages,
            static fn (PageAuditPage $page): bool => $page->route === 'api_product_create'
        );
        $scenarioPage = array_values($scenarioPages)[0] ?? null;
        $this->assertInstanceOf(PageAuditPage::class, $scenarioPage);
        $this->assertSame(PageAuditUrlSource::SCENARIO, $scenarioPage->source);
        $this->assertSame(201, $scenarioPage->statusCode);
        $this->assertStringContainsString(ProductCreatePageAuditScenario::NAME, (string) $scenarioPage->requestBody);

        $routes = array_map(static fn (PageAuditPage $page): string => $page->route, $run->pages);
        $this->assertNotContains('skipped_page', $routes);
        $this->assertNotContains('skipped_action', $routes);

        $skippedKeys = [];
        foreach ($run->skippedRoutes as $skippedRoute) {
            $skippedKeys[] = $skippedRoute->method . ' ' . $skippedRoute->route;
        }

        foreach ($expectedSkipped as $key) {
            $this->assertContains($key, $skippedKeys, $key);
        }

        $connection = $this->connection($kernel);
        $sourceProducts = $connection->fetchAllAssociative('SELECT name, archived FROM product ORDER BY id');
        $expectedProducts = [
            ['name' => 'Apple', 'archived' => 0],
            ['name' => 'Water', 'archived' => 0]
        ];
        $this->assertSame($expectedProducts, $sourceProducts);

        $sandboxPath = self::APP_DIRECTORY . '/var/app_page_audit.db';
        $this->assertFileExists($sandboxPath);
        $kernel->shutdown();
    }

    public static function provideAuditOpensEveryRouteCases(): Generator
    {
        $commonStatuses = [
            'GET home' => 200,
            'GET product_list' => 200,
            'GET product_new' => 200,
            'GET product_show' => 200,
            'GET product_edit' => 200,
            'GET report' => 200,
            'GET report_category' => 200,
            'GET api_product_list' => 200,
            'GET weather' => 200,
            'GET broken' => 500,
            'POST product_new' => 302,
            'POST product_edit' => 302,
            'POST product_import' => 302,
            'POST product_delete' => 302,
            'POST api_product_create' => 201,
            'PATCH api_product_archive' => 200
        ];

        $openApiStatuses = [...$commonStatuses, 'GET api_stats' => 200];

        yield 'without OpenAPI' => [
            'dev',
            $commonStatuses,
            ['GET api_stats']
        ];
        yield 'with OpenAPI' => [
            'openapi',
            $openApiStatuses,
            []
        ];
    }

    private function prepareApplication(string $environment): void
    {
        $filesystem = new Filesystem;
        $varDirectory = self::APP_DIRECTORY . '/var';
        $environmentFiles = [
            $varDirectory . '/app.db',
            $varDirectory . '/app_page_audit.db',
            $varDirectory . '/cache/' . $environment
        ];
        $filesystem->remove($environmentFiles);
        $filesystem->mkdir($varDirectory);

        $this->runConsole($environment, ['cache:clear', '--no-warmup']);
        $this->runConsole($environment, ['doctrine:schema:create']);
        $this->runPhp($environment, ['seed.php']);
    }

    private function startServer(string $environment): string
    {
        $port = $this->freePort();
        $address = '127.0.0.1:' . $port;
        $command = [
            PHP_BINARY,
            '-S',
            $address,
            '-t',
            'public',
            'public/index.php'
        ];
        $this->server = new Process($command, self::APP_DIRECTORY, ['APP_ENV' => $environment]);
        $this->server->disableOutput();
        $this->server->setTimeout(null);
        $this->server->start();

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port);
            if ($socket !== false) {
                fclose($socket);

                return 'http://' . $address;
            }

            usleep(100_000);
        }

        throw new RuntimeException('The PHP built-in server did not start.');
    }

    /**
     * @param list<string> $arguments
     */
    private function runConsole(string $environment, array $arguments): void
    {
        $this->runPhp($environment, ['console', ...$arguments]);
    }

    /**
     * @param list<string> $arguments
     */
    private function runPhp(string $environment, array $arguments): void
    {
        $command = [PHP_BINARY, ...$arguments];
        $process = new Process($command, self::APP_DIRECTORY, ['APP_ENV' => $environment], null, self::TIMEOUT_SECONDS);
        $process->mustRun();
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('No free port.');
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $parts = explode(':', $name);

        return (int) end($parts);
    }

    private function lastRun(Kernel $kernel): PageAuditRun
    {
        $cache = $kernel->getContainer()->get('cache.app');
        $this->assertInstanceOf(CacheItemPoolInterface::class, $cache);

        $runIds = $cache->getItem('page_audit_runs')->get();
        $this->assertIsArray($runIds);

        $runId = $runIds[0] ?? null;
        $this->assertIsString($runId);

        $runKey = 'page_audit_run_' . $runId;
        $run = $cache->getItem($runKey)->get();
        $this->assertInstanceOf(PageAuditRun::class, $run);

        return $run;
    }

    private function connection(Kernel $kernel): Connection
    {
        $doctrine = $kernel->getContainer()->get('doctrine');
        $this->assertInstanceOf(ManagerRegistry::class, $doctrine);

        $connection = $doctrine->getConnection();
        $this->assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
