<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditCredentials,
    PageAuditResponse,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Danilovl\PageAuditBundle\Service\{
    PageAuditMetricsStorage,
    PageAuditOpenApiProvider,
    PageAuditRequester,
    PageAuditRunStorage,
    PageAuditSignatureService
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditSettingsTrait,
    PageAuditTemporaryDirectoryTrait
};
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Routing\{
    Route,
    RouteCollection,
    RouterInterface
};
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PageAuditOpenApiProviderTest extends TestCase
{
    use PageAuditSettingsTrait;
    use PageAuditTemporaryDirectoryTrait;

    private const string JSON_DOCUMENT = '{"openapi":"3.0.0","paths":{"/api/products":{"post":{"requestBody":{"content":{"application/json":{"schema":{"type":"object"}}}}}}}}';

    private const string YAML_DOCUMENT = <<<'YAML'
        openapi: 3.0.0
        paths:
          /api/orders:
            get:
              parameters:
                - name: page
                  in: query
                  required: true
                  schema:
                    type: integer
                    example: 2
        YAML;

    private string $projectDir;

    private ArrayAdapter $cachePool;

    protected function setUp(): void
    {
        $this->projectDir = $this->createTemporaryDirectory();
        $this->cachePool = new ArrayAdapter;
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
    }

    public function testConfiguredSourcesWin(): void
    {
        $provider = $this->createProvider(['docs/api.json', 'https://example.com/openapi.json']);

        $sources = $provider->sources();

        $this->assertSame(['docs/api.json', 'https://example.com/openapi.json'], $sources);
    }

    public function testSourceDetectedByRouteName(): void
    {
        $routes = new RouteCollection;
        $route = new Route('/api/doc.json');
        $routes->add('api_doc', $route);
        $router = $this->createRouter($routes, '/api/doc.json');
        $provider = $this->createProvider(router: $router);

        $sources = $provider->sources();

        $this->assertSame(['/api/doc.json'], $sources);
    }

    public function testSourceDetectedByPath(): void
    {
        $routes = new RouteCollection;
        $postRoute = new Route(path: '/swagger.json', methods: ['POST']);
        $getRoute = new Route(path: '/v1/openapi.json', methods: ['GET']);
        $routes->add('swagger_post', $postRoute);
        $routes->add('custom_openapi', $getRoute);
        $router = $this->createRouter($routes, '/v1/openapi.json');
        $provider = $this->createProvider(router: $router);

        $sources = $provider->sources();

        $this->assertSame(['/v1/openapi.json'], $sources);
    }

    public function testNoSourceWithoutDocRoute(): void
    {
        $routes = new RouteCollection;
        $route = new Route('/products');
        $routes->add('product_list', $route);
        $router = $this->createRouter($routes, '/products');
        $provider = $this->createProvider(router: $router);

        $sources = $provider->sources();

        $this->assertSame([], $sources);
    }

    public function testLoadsDirectoryDocuments(): void
    {
        $this->writeTemporaryFile('openapi/products.json', self::JSON_DOCUMENT);
        $this->writeTemporaryFile('openapi/nested/orders.yaml', self::YAML_DOCUMENT);
        $this->writeTemporaryFile('openapi/readme.txt', 'not a document');
        $this->writeTemporaryFile('openapi/other.json', '{"name":"not openapi"}');
        $provider = $this->createProvider(['openapi']);
        $run = $this->createRun('run-1');
        $credentials = new PageAuditCredentials;

        $openApi = $provider->get($run, $credentials);

        $hasProducts = $openApi->hasOperation('/api/products', 'post');
        $hasOrders = $openApi->hasOperation('/api/orders', 'get');
        $orderParameters = $openApi->queryParameters('/api/orders', 'get');
        $this->assertTrue($hasProducts);
        $this->assertTrue($hasOrders);
        $this->assertCount(1, $orderParameters);
        $this->assertSame('2', $orderParameters[0]->example);
    }

    public function testLoadsFilesByPattern(): void
    {
        $this->writeTemporaryFile('specs/products.json', self::JSON_DOCUMENT);
        $this->writeTemporaryFile('specs/orders.yml', self::YAML_DOCUMENT);
        $provider = $this->createProvider(['specs/*.json']);
        $run = $this->createRun('run-1');
        $credentials = new PageAuditCredentials;

        $openApi = $provider->get($run, $credentials);

        $hasProducts = $openApi->hasOperation('/api/products', 'post');
        $hasOrders = $openApi->hasOperation('/api/orders', 'get');
        $this->assertTrue($hasProducts);
        $this->assertFalse($hasOrders);
    }

    public function testLoadsAbsoluteFile(): void
    {
        $path = $this->writeTemporaryFile('orders.yaml', self::YAML_DOCUMENT);
        $provider = $this->createProvider([$path]);
        $run = $this->createRun('run-1');
        $credentials = new PageAuditCredentials;

        $openApi = $provider->get($run, $credentials);

        $hasOrders = $openApi->hasOperation('/api/orders', 'get');
        $this->assertTrue($hasOrders);
    }

    public function testLoadsExternalUrl(): void
    {
        $response = new MockResponse(self::JSON_DOCUMENT);
        $httpClient = new MockHttpClient($response);
        $provider = $this->createProvider(
            sources: ['https://example.com/openapi.json'],
            httpClient: $httpClient
        );
        $run = $this->createRun('run-1');
        $credentials = new PageAuditCredentials;

        $openApi = $provider->get($run, $credentials);

        $hasProducts = $openApi->hasOperation('/api/products', 'post');
        $this->assertTrue($hasProducts);
    }

    public function testFailingExternalUrlIsSkipped(): void
    {
        $response = new MockResponse('error', ['http_code' => 500]);
        $httpClient = new MockHttpClient($response);
        $provider = $this->createProvider(
            sources: ['https://example.com/openapi.json'],
            httpClient: $httpClient
        );
        $run = $this->createRun('run-1');
        $credentials = new PageAuditCredentials;

        $openApi = $provider->get($run, $credentials);

        $this->assertSame([], $openApi->requestSchemas);
    }

    public function testLoadsApplicationUrl(): void
    {
        $response = new PageAuditResponse(
            statusCode: 200,
            contentType: 'application/json',
            location: null,
            setCookies: [],
            body: self::JSON_DOCUMENT,
            totalMs: 1.0,
            ttfbMs: 1.0
        );
        $requester = $this->createStub(PageAuditRequester::class);
        $requester->method('request')->willReturn($response);
        $provider = $this->createProvider(
            sources: ['/api/doc.json'],
            requester: $requester
        );
        $run = $this->createRun('run-1');
        $credentials = new PageAuditCredentials;

        $openApi = $provider->get($run, $credentials);

        $hasProducts = $openApi->hasOperation('/api/products', 'post');
        $this->assertTrue($hasProducts);
    }

    public function testDocumentsAreCachedPerRun(): void
    {
        $path = $this->writeTemporaryFile('openapi.json', self::JSON_DOCUMENT);
        $provider = $this->createProvider([$path]);
        $credentials = new PageAuditCredentials;
        $firstRun = $this->createRun('run-1');
        $provider->get($firstRun, $credentials);
        unlink($path);

        $sameRunOpenApi = $provider->get($firstRun, $credentials);
        $otherProvider = $this->createProvider([$path]);
        $storedOpenApi = $otherProvider->get($firstRun, $credentials);
        $secondRun = $this->createRun('run-2');
        $newRunOpenApi = $provider->get($secondRun, $credentials);

        $hasSameRunOperation = $sameRunOpenApi->hasOperation('/api/products', 'post');
        $hasStoredOperation = $storedOpenApi->hasOperation('/api/products', 'post');
        $hasNewRunOperation = $newRunOpenApi->hasOperation('/api/products', 'post');
        $this->assertTrue($hasSameRunOperation);
        $this->assertTrue($hasStoredOperation);
        $this->assertFalse($hasNewRunOperation);
    }

    /**
     * @param list<string> $sources
     */
    private function createProvider(
        array $sources = [],
        ?RouterInterface $router = null,
        ?HttpClientInterface $httpClient = null,
        ?PageAuditRequester $requester = null
    ): PageAuditOpenApiProvider {
        $config = [
            'simulation' => ['openapi' => $sources]
        ];
        $settings = $this->createSettings($config);
        $emptyRoutes = new RouteCollection;

        return new PageAuditOpenApiProvider(
            router: $router ?? $this->createRouter($emptyRoutes, '/'),
            settings: $settings,
            pageAuditRequester: $requester ?? $this->createStub(PageAuditRequester::class),
            pageAuditSignatureService: new PageAuditSignatureService('secret'),
            pageAuditMetricsStorage: new PageAuditMetricsStorage($this->cachePool),
            pageAuditRunStorage: new PageAuditRunStorage($this->cachePool),
            httpClient: $httpClient ?? new MockHttpClient,
            projectDir: $this->projectDir
        );
    }

    private function createRouter(RouteCollection $routes, string $generatedUrl): RouterInterface
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routes);
        $router->method('generate')->willReturn($generatedUrl);

        return $router;
    }

    private function createRun(string $id): PageAuditRun
    {
        $createdAt = new DateTimeImmutable;

        return new PageAuditRun(
            id: $id,
            status: PageAuditRunStatus::RUNNING,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 100,
            createdAt: $createdAt
        );
    }
}
