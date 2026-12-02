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
use Danilovl\PageAuditBundle\Service\PageAuditWritePlanner;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class PageAuditWritePlannerTest extends PageAuditKernelTestCase
{
    private const string FORM_HTML = '<html><body>'
        . '<form method="post" action="/products/new"><input name="product[name]" required><input type="hidden" name="product[_token]" value="token"></form>'
        . '<form method="post" action="/products/new"><input name="other"></form>'
        . '<form method="get" action="/products/"><input name="q"></form>'
        . '<form method="post" action="https://external.example/save"><input name="a"></form>'
        . '<form method="post" action="/skipped/action"><input name="a"></form>'
        . '</body></html>';

    private PageAuditWritePlanner $writePlanner;

    private PageAuditSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSandbox();
        $this->writePlanner = $this->service(PageAuditWritePlanner::class);
        $this->settings = $this->service(PageAuditSettings::class);
    }

    public function testPlanSplitsWriteRoutes(): void
    {
        $run = $this->createRun();
        $openApi = new PageAuditOpenApi;

        $this->writePlanner->plan($run, $this->settings, $openApi);
        $queueRoutes = $this->routes($run->queue);
        $deleteRoutes = $this->routes($run->deleteQueue);
        sort($queueRoutes);

        $expectedRoutes = [
            'api_product_archive',
            'api_product_create',
            'product_edit',
            'product_import',
            'product_new'
        ];
        $this->assertSame($expectedRoutes, $queueRoutes);
        $this->assertSame(['product_delete'], $deleteRoutes);
        $this->assertSame([], $run->skippedRoutes);
        $this->assertSame([], $run->forms);
    }

    public function testPlannedItemsHaveBodies(): void
    {
        $run = $this->createRun();
        $openApi = new PageAuditOpenApi;

        $this->writePlanner->plan($run, $this->settings, $openApi);
        $items = $this->itemsByRoute($run->queue);
        $scenarioItem = $items['api_product_create'];
        $archiveItem = $items['api_product_archive'];
        $importItem = $items['product_import'];
        $editItem = $items['product_edit'];

        $this->assertSame(PageAuditUrlSource::SCENARIO, $scenarioItem->source);
        $this->assertSame('application/json', $scenarioItem->contentType);
        $this->assertSame('{"name":"Scenario product","price":2.5,"categoryId":2}', $scenarioItem->body);
        $this->assertSame('PATCH', $archiveItem->method);
        $this->assertSame('/api/products/1/archive', $archiveItem->url);
        $this->assertSame('{"archived":true}', $archiveItem->body);
        $this->assertSame(PageAuditPageType::API, $archiveItem->type);
        $this->assertTrue($archiveItem->isDatabaseUrl);
        $this->assertSame(PageAuditUrlSource::CODE, $importItem->source);
        $this->assertSame('title=Page%20audit&categoryId=2', $importItem->body);
        $this->assertSame('application/x-www-form-urlencoded', $importItem->contentType);
        $this->assertSame('/products/1/edit', $editItem->url);
        $this->assertSame(PageAuditUrlSource::EMPTY_BODY, $editItem->source);
    }

    public function testRoutesWithoutRecordsAreSkipped(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');
        $openApi = new PageAuditOpenApi;

        $this->writePlanner->plan($run, $this->settings, $openApi);
        $skippedMethods = [];
        foreach ($run->skippedRoutes as $skippedRoute) {
            $this->assertSame(PageAuditSkipReason::NO_RECORDS, $skippedRoute->reason);
            $skippedRouteName = $skippedRoute->route;
            $skippedMethods[$skippedRouteName] = $skippedRoute->method;
        }

        ksort($skippedMethods);
        $expectedMethods = [
            'api_product_archive' => 'PATCH',
            'product_delete' => 'POST',
            'product_edit' => 'POST'
        ];
        $this->assertSame($expectedMethods, $skippedMethods);
        $this->assertSame([], $run->deleteQueue);
    }

    public function testCollectFormsOncePerRoute(): void
    {
        $run = $this->createRun();

        $this->writePlanner->collectForms($run, self::FORM_HTML, '/products/new', $this->settings);
        $form = $run->forms[0];

        $this->assertCount(1, $run->forms);
        $this->assertSame('product_new', $form->route);
        $this->assertSame('/products/new', $form->url);
        $this->assertSame('/products/new', $form->referer);
        $this->assertSame(PageAuditUrlSource::FORM, $form->source);
        $this->assertSame('POST', $form->method);
        $this->assertStringContainsString('product%5B_token%5D=token', (string) $form->body);
    }

    public function testCollectedFormReplacesRouteItem(): void
    {
        $run = $this->createRun();
        $openApi = new PageAuditOpenApi;

        $this->writePlanner->collectForms($run, self::FORM_HTML, '/products/new', $this->settings);
        $this->writePlanner->plan($run, $this->settings, $openApi);
        $items = $this->itemsByRoute($run->queue);
        $productNewRoutes = array_filter(
            $run->queue,
            static fn (PageAuditQueueItem $item): bool => $item->route === 'product_new'
        );

        $this->assertCount(1, $productNewRoutes);
        $this->assertSame(PageAuditUrlSource::FORM, $items['product_new']->source);
        $this->assertSame('/products/new', $items['product_new']->referer);
    }

    public function testFindFormItemForRoute(): void
    {
        $run = $this->createRun();
        $item = new PageAuditQueueItem(
            url: '/products/new',
            route: 'product_new',
            type: PageAuditPageType::PAGE,
            source: PageAuditUrlSource::FORM,
            method: 'POST'
        );

        $formItem = $this->writePlanner->findFormItem($run, self::FORM_HTML, $item, $this->settings);

        $this->assertNotNull($formItem);
        $this->assertSame('product_new', $formItem->route);
        $this->assertStringContainsString('product%5B_token%5D=token', (string) $formItem->body);
    }

    #[DataProvider('provideIsDeleteCases')]
    public function testIsDelete(
        string $route,
        string $method,
        bool $expected
    ): void {
        $item = new PageAuditQueueItem(
            url: '/x',
            route: $route,
            type: PageAuditPageType::PAGE,
            source: PageAuditUrlSource::ROUTE,
            method: $method
        );

        $isDelete = $this->writePlanner->isDelete($item, $this->settings);

        $this->assertSame($expected, $isDelete);
    }

    public static function provideIsDeleteCases(): Generator
    {
        yield 'delete route name' => ['product_delete', 'POST', true];
        yield 'remove route name' => ['cart_remove_item', 'POST', true];
        yield 'delete method' => ['api_product', 'DELETE', true];
        yield 'create route' => ['product_new', 'POST', false];
        yield 'word inside name' => ['undeleted_list', 'POST', false];
    }

    /**
     * @param list<PageAuditQueueItem> $items
     * @return list<string>
     */
    private function routes(array $items): array
    {
        return array_map(static fn (PageAuditQueueItem $item): string => $item->route, $items);
    }

    /**
     * @param list<PageAuditQueueItem> $items
     * @return array<string, PageAuditQueueItem>
     */
    private function itemsByRoute(array $items): array
    {
        $itemsByRoute = [];
        foreach ($items as $item) {
            $itemRoute = $item->route;
            $itemsByRoute[$itemRoute] = $item;
        }

        return $itemsByRoute;
    }
}
