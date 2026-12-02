<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\Service\PageAuditScenarioRegistry;
use Danilovl\PageAuditBundle\Tests\App\PageAudit\ProductCreatePageAuditScenario;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class PageAuditScenarioRegistryTest extends PageAuditKernelTestCase
{
    private PageAuditScenarioRegistry $scenarioRegistry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSandbox();
        $this->scenarioRegistry = $this->service(PageAuditScenarioRegistry::class);
    }

    #[DataProvider('provideIsSkippedCases')]
    public function testIsSkipped(string $route, bool $expected): void
    {
        $isSkipped = $this->scenarioRegistry->isSkipped($route);

        $this->assertSame($expected, $isSkipped);
    }

    public function testClassAttributeCreatesScenario(): void
    {
        $run = $this->createRun();

        $scenario = $this->scenarioRegistry->get('skipped_page', $run);

        $this->assertNotNull($scenario);
        $this->assertSame('skipped_page', $scenario->route);
        $this->assertTrue($scenario->isSkipped);
        $this->assertFalse($scenario->hasBody());
    }

    public function testScenarioClassIsAutoconfigured(): void
    {
        $hasProductScenario = $this->scenarioRegistry->hasClassScenario('api_product_create');
        $hasListScenario = $this->scenarioRegistry->hasClassScenario('product_list');

        $this->assertTrue($hasProductScenario);
        $this->assertFalse($hasListScenario);
        $this->assertSame(3, $this->scenarioRegistry->count());
    }

    public function testRouteWithoutScenario(): void
    {
        $run = $this->createRun();

        $scenario = $this->scenarioRegistry->get('product_list', $run);

        $this->assertNull($scenario);
    }

    public function testClassScenarioUsesSandbox(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->insert('category', ['name' => 'Sandbox category']);

        $scenario = $this->scenarioRegistry->get('api_product_create', $run);

        $expectedJson = [
            'name' => ProductCreatePageAuditScenario::NAME,
            'price' => 2.5,
            'categoryId' => 3
        ];
        $this->assertNotNull($scenario);
        $this->assertSame('api_product_create', $scenario->route);
        $this->assertSame($expectedJson, $scenario->json);
        $this->assertTrue($scenario->hasBody());
        $this->assertFalse($scenario->isSkipped);
    }

    public function testClassScenarioIsCachedPerRun(): void
    {
        $run = $this->createRun();
        $otherRun = $this->createRun();
        $firstScenario = $this->scenarioRegistry->get('api_product_create', $run);
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->insert('category', ['name' => 'Sandbox category']);

        $cachedScenario = $this->scenarioRegistry->get('api_product_create', $run);
        $otherScenario = $this->scenarioRegistry->get('api_product_create', $otherRun);

        $this->assertNotNull($firstScenario);
        $this->assertNotNull($otherScenario);
        $this->assertSame($firstScenario, $cachedScenario);
        $this->assertSame(2, $firstScenario->json['categoryId']);
        $this->assertSame(3, $otherScenario->json['categoryId']);
    }

    public function testClassScenarioWithoutData(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');
        $sandboxConnection->executeStatement('DELETE FROM category');

        $scenario = $this->scenarioRegistry->get('api_product_create', $run);

        $this->assertNull($scenario);
    }

    public function testFindByUnknownFormId(): void
    {
        $run = $this->createRun();

        $scenario = $this->scenarioRegistry->findByFormId('missing_form', $run);

        $this->assertNull($scenario);
    }

    public static function provideIsSkippedCases(): Generator
    {
        yield 'skipped page' => ['skipped_page', true];
        yield 'skipped action' => ['skipped_action', true];
        yield 'normal page' => ['product_list', false];
        yield 'class scenario' => ['api_product_create', false];
        yield 'unknown route' => ['missing_route', false];
    }
}
