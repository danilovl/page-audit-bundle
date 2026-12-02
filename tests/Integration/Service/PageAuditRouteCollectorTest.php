<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditOpenApi,
    PageAuditQueueItem,
    PageAuditSettings
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditSkipReason,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Service\PageAuditRouteCollector;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class PageAuditRouteCollectorTest extends PageAuditKernelTestCase
{
    private PageAuditRouteCollector $routeCollector;

    private PageAuditSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSandbox();
        $this->routeCollector = $this->service(PageAuditRouteCollector::class);
        $this->settings = $this->service(PageAuditSettings::class);
    }

    public function testInitialItemsWithoutParameters(): void
    {
        $items = $this->routeCollector->initialItems($this->settings);
        $routes = array_map(static fn (PageAuditQueueItem $item): string => $item->route, $items);

        $expectedRoutes = [
            'home',
            'weather',
            'broken',
            'product_list',
            'product_new',
            'report',
            'api_product_list',
            'api_stats'
        ];
        $this->assertSame($expectedRoutes, $routes);
    }

    public function testInitialItemsHaveTypes(): void
    {
        $items = $this->routeCollector->initialItems($this->settings);
        $itemsByRoute = [];
        foreach ($items as $item) {
            $itemRoute = $item->route;
            $itemsByRoute[$itemRoute] = $item;
        }

        $this->assertSame('/products/', $itemsByRoute['product_list']->url);
        $this->assertSame(PageAuditPageType::PAGE, $itemsByRoute['product_list']->type);
        $this->assertSame(PageAuditPageType::API, $itemsByRoute['api_stats']->type);
        $this->assertSame(PageAuditUrlSource::ROUTE, $itemsByRoute['home']->source);
        $this->assertSame('GET', $itemsByRoute['home']->method);
    }

    #[DataProvider('provideMatchCases')]
    public function testMatch(
        string $url,
        string $method,
        ?string $expectedRoute
    ): void {
        $match = $this->routeCollector->match($url, $this->settings, $method);

        $this->assertSame($expectedRoute, $match?->route);
    }

    public function testMatchKeepsParameters(): void
    {
        $match = $this->routeCollector->match('/products/7/edit?tab=1', $this->settings);

        $this->assertNotNull($match);
        $this->assertSame('/products/7/edit?tab=1', $match->url);
        $this->assertSame(['id' => '7'], $match->parameters->values);
    }

    public function testMatchAllRoutesByMethod(): void
    {
        $productRoutes = $this->routeCollector->matchAllRoutes('/api/products');
        $missingRoutes = $this->routeCollector->matchAllRoutes('/missing');

        $this->assertSame(['api_product_list', 'api_product_create'], $productRoutes);
        $this->assertSame([], $missingRoutes);
    }

    public function testGuessUrlFromDatabase(): void
    {
        $run = $this->createRun(null, self::OTHER_ID);

        $guessUrl = $this->routeCollector->guessUrl($run, 'product_show', 0);

        $this->assertSame('/products/2', $guessUrl->url);
        $this->assertTrue($guessUrl->isFromDatabase);
        $this->assertSame([], $guessUrl->missing);
        $this->assertFalse($guessUrl->hasNoRecords);
    }

    public function testGuessUrlWithoutRecords(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');

        $guessUrl = $this->routeCollector->guessUrl($run, 'product_edit', 0);

        $this->assertNull($guessUrl->url);
        $this->assertSame(['id'], $guessUrl->missing);
        $this->assertTrue($guessUrl->hasNoRecords);
    }

    public function testGuessUrlOfUnknownRoute(): void
    {
        $run = $this->createRun();

        $guessUrl = $this->routeCollector->guessUrl($run, 'missing_route', 0);

        $this->assertNull($guessUrl->url);
        $this->assertFalse($guessUrl->isFromDatabase);
    }

    public function testFailedClassScenarioHasNoUrl(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');
        $sandboxConnection->executeStatement('DELETE FROM category');

        $guessUrl = $this->routeCollector->guessUrl($run, 'api_product_create', 0);

        $this->assertNull($guessUrl->url);
        $this->assertTrue($guessUrl->hasNoRecords);
    }

    public function testGuessSkipsSkippedRoutes(): void
    {
        $run = $this->createRun();
        $run->routeCounts = ['home' => 1];

        $guessResult = $this->routeCollector->guess($run, $this->settings);
        $urls = [];
        $sources = [];
        foreach ($guessResult->items as $item) {
            $itemRoute = $item->route;
            $urls[$itemRoute] = $item->url;
            $sources[$itemRoute] = $item->source;
        }

        $this->assertArrayNotHasKey('home', $urls);
        $this->assertArrayNotHasKey('skipped_page', $urls);
        $this->assertArrayNotHasKey('app_login', $urls);
        $this->assertSame('/products/1', $urls['product_show']);
        $this->assertSame('/report/category/2', $urls['report_category']);
        $this->assertSame(PageAuditUrlSource::DATABASE, $sources['product_show']);
        $this->assertSame(PageAuditUrlSource::GUESS, $sources['weather']);
        $this->assertSame([], $guessResult->skippedRoutes);
    }

    public function testGuessReportsRoutesWithoutRecords(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');

        $guessResult = $this->routeCollector->guess($run, $this->settings);
        $reasons = [];
        foreach ($guessResult->skippedRoutes as $skippedRoute) {
            $skippedRouteName = $skippedRoute->route;
            $reasons[$skippedRouteName] = $skippedRoute->reason;
        }

        $this->assertSame(PageAuditSkipReason::NO_RECORDS, $reasons['product_show']);
        $this->assertSame(PageAuditSkipReason::NO_RECORDS, $reasons['product_edit']);
        $this->assertCount(2, $reasons);
    }

    public function testLearnedParametersAreUsed(): void
    {
        $run = $this->createRun();
        $match = $this->routeCollector->match('/products/2', $this->settings);
        $this->assertNotNull($match);

        $this->routeCollector->learn($run, $match);

        $this->assertContains('2', $run->learnedParameters);
    }

    public function testCountPlanned(): void
    {
        $plannedCount = $this->routeCollector->countPlanned($this->settings, 800);
        $limitedCount = $this->routeCollector->countPlanned($this->settings, 5);
        $writeRoutes = $this->routeCollector->writeRoutes($this->settings);
        $writeRouteNames = array_keys($writeRoutes);
        sort($writeRouteNames);

        $expectedWriteRoutes = [
            'api_product_archive',
            'api_product_create',
            'product_delete',
            'product_edit',
            'product_import',
            'product_new'
        ];
        $this->assertSame($expectedWriteRoutes, $writeRouteNames);
        $this->assertSame(17, $plannedCount);
        $this->assertSame(11, $limitedCount);
    }

    public function testWriteSkippedByAttribute(): void
    {
        $isSkippedActionSkipped = $this->routeCollector->isWriteSkipped('skipped_action', $this->settings);
        $isLoginSkipped = $this->routeCollector->isWriteSkipped('app_login', $this->settings);
        $isImportSkipped = $this->routeCollector->isWriteSkipped('product_import', $this->settings);

        $this->assertTrue($isSkippedActionSkipped);
        $this->assertTrue($isLoginSkipped);
        $this->assertFalse($isImportSkipped);
    }

    public function testApplyQueryKeepsExistingQuery(): void
    {
        $run = $this->createRun();
        $openApi = new PageAuditOpenApi;

        $url = $this->routeCollector->applyQuery($run, 'report_category', '/report/category/1?period=month', $openApi);

        $this->assertSame('/report/category/1?period=month', $url);
    }

    public function testApplyQueryAddsRequiredValues(): void
    {
        $run = $this->createRun();
        $openApi = new PageAuditOpenApi;

        $categoryUrl = $this->routeCollector->applyQuery($run, 'report_category', '/report/category/1', $openApi);
        $homeUrl = $this->routeCollector->applyQuery($run, 'home', '/', $openApi);

        $this->assertSame('/report/category/1?period=week', $categoryUrl);
        $this->assertSame('/', $homeUrl);
    }

    public function testFillQueryAddsOptionalValues(): void
    {
        $run = $this->createRun();
        $openApi = new PageAuditOpenApi;

        $filledUrl = $this->routeCollector->fillQuery($run, 'report', '/report?from=2024-01-01', $openApi);
        $unchangedUrl = $this->routeCollector->fillQuery($run, 'home', '/', $openApi);
        $today = date('Y-m-d');

        $expectedUrl = '/report?from=2024-01-01&to=' . $today;
        $this->assertSame($expectedUrl, $filledUrl);
        $this->assertNull($unchangedUrl);
    }

    #[DataProvider('providePageTypeCases')]
    public function testPageType(string $url, PageAuditPageType $expected): void
    {
        $pageType = $this->routeCollector->pageType($url);

        $this->assertSame($expected, $pageType);
    }

    public static function provideMatchCases(): Generator
    {
        yield 'show page' => ['/products/1', 'GET', 'product_show'];
        yield 'absolute url' => ['http://localhost/products/', 'GET', 'product_list'];
        yield 'write route' => ['/products/1/delete', 'POST', 'product_delete'];
        yield 'write route without get' => ['/products/1/delete', 'GET', null];
        yield 'skipped controller' => ['/skipped/page', 'GET', null];
        yield 'skipped controller write' => ['/skipped/action', 'POST', null];
        yield 'skipped login' => ['/login', 'GET', null];
        yield 'audit page' => ['/page-audit/', 'GET', null];
        yield 'unknown path' => ['/missing', 'GET', null];
        yield 'empty url' => ['', 'GET', null];
    }

    public static function providePageTypeCases(): Generator
    {
        yield 'api path' => ['/api/products', PageAuditPageType::API];
        yield 'api url with query' => ['http://localhost/api/stats?metric=sales', PageAuditPageType::API];
        yield 'page path' => ['/products/', PageAuditPageType::PAGE];
        yield 'api word inside path' => ['/report/api/x', PageAuditPageType::PAGE];
    }
}
