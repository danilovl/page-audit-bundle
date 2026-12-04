<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\Service\PageAuditParameterResolver;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class PageAuditParameterResolverTest extends PageAuditKernelTestCase
{
    private PageAuditParameterResolver $parameterResolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSandbox();
        $this->parameterResolver = $this->service(PageAuditParameterResolver::class);
    }

    #[DataProvider('provideOwnedRecordComesFirstCases')]
    public function testOwnedRecordComesFirst(
        ?string $userId,
        int $offset,
        ?string $expectedId
    ): void {
        $run = $this->createRun(null, $userId);

        $values = $this->parameterResolver->entityValues($run, 'product_show', ['id'], $offset);

        $this->assertSame($expectedId, $values->get('id'));
    }

    public function testValuesComeFromSandbox(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxProduct = [
            'name' => 'Sandbox product',
            'price' => 4.0,
            'archived' => 0,
            'owner_id' => 1
        ];
        $sandboxConnection->insert('product', $sandboxProduct);

        $values = $this->parameterResolver->entityValues($run, 'product_show', ['id'], 0);
        $applicationCount = $this->connection()->fetchOne('SELECT COUNT(*) FROM product');

        $this->assertSame('3', $values->get('id'));
        $this->assertSame(2, $this->toInt($applicationCount));
    }

    public function testEmptyTableHasNoValues(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->executeStatement('DELETE FROM product');

        $values = $this->parameterResolver->entityValues($run, 'product_show', ['id'], 0);

        $this->assertTrue($values->isEmpty());
    }

    public function testEntityWithoutOwnerUsesLatest(): void
    {
        $run = $this->createRun();

        $values = $this->parameterResolver->entityValues($run, 'report_category', ['id'], 0);

        $this->assertSame('2', $values->get('id'));
    }

    public function testUnknownRouteHasNoValues(): void
    {
        $run = $this->createRun();

        $values = $this->parameterResolver->entityValues($run, 'missing_route', ['id'], 0);
        $emptyValues = $this->parameterResolver->entityValues($run, 'product_show', [], 0);

        $this->assertTrue($values->isEmpty());
        $this->assertTrue($emptyValues->isEmpty());
    }

    public function testEntityVariables(): void
    {
        $productVariables = $this->parameterResolver->entityVariables('product_show', ['id']);
        $reportVariables = $this->parameterResolver->entityVariables('report', []);
        $missingVariables = $this->parameterResolver->entityVariables('missing_route', ['id']);

        $this->assertSame(['id'], $productVariables);
        $this->assertSame([], $reportVariables);
        $this->assertSame([], $missingVariables);
    }

    #[DataProvider('provideScalarValueCases')]
    public function testScalarValue(
        string $route,
        string $variable,
        ?string $expected
    ): void {
        $value = $this->parameterResolver->scalarValue($route, $variable);

        $this->assertSame($expected, $value);
    }

    #[DataProvider('provideIdForNameCases')]
    public function testIdForName(string $name, ?string $expected): void
    {
        $run = $this->createRun();

        $id = $this->parameterResolver->idForName($run, $name);

        $this->assertSame($expected, $id);
    }

    public function testIdForNameReadsSandbox(): void
    {
        $run = $this->createRun();
        $sandboxConnection = $this->sandboxConnection($run);
        $sandboxConnection->insert('category', ['name' => 'Sandbox category']);

        $id = $this->parameterResolver->idForName($run, 'categoryId');
        $secondId = $this->parameterResolver->idForName($run, 'categoryId', 1);

        $this->assertSame('3', $id);
        $this->assertSame('2', $secondId);
    }

    public static function provideOwnedRecordComesFirstCases(): Generator
    {
        yield 'admin owns first product' => [self::ADMIN_ID, 0, '1'];
        yield 'other user owns second product' => [self::OTHER_ID, 0, '2'];
        yield 'next record of admin' => [self::ADMIN_ID, 1, '2'];
        yield 'offset after last record' => [self::ADMIN_ID, 2, null];
        yield 'no user takes latest' => [null, 0, '2'];
    }

    public static function provideScalarValueCases(): Generator
    {
        yield 'numeric requirement' => ['report_category', 'id', '1'];
        yield 'enum argument' => ['report_category', 'period', 'week'];
        yield 'unknown route' => ['missing_route', 'id', null];
    }

    public static function provideIdForNameCases(): Generator
    {
        yield 'camel case' => ['categoryId', '2'];
        yield 'snake case' => ['category_id', '2'];
        yield 'owned record first' => ['productIds', '1'];
        yield 'association field' => ['ownerId', '2'];
        yield 'unknown name' => ['warehouseId', null];
    }
}
