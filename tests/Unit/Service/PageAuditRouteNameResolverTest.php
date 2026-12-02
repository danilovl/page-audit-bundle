<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Service\PageAuditRouteNameResolver;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditSettingsTrait;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRouteNameResolverTest extends TestCase
{
    use PageAuditSettingsTrait;

    private PageAuditRouteNameResolver $resolver;

    protected function setUp(): void
    {
        $settings = $this->createSettings();
        $this->resolver = new PageAuditRouteNameResolver($settings);
    }

    public function testFamiliesSkipActionOnlySlices(): void
    {
        $families = $this->resolver->families('api_product_category_edit');

        $expected = [
            'product_category_edit',
            'product_category',
            'category_edit',
            'product',
            'category'
        ];
        $this->assertSame($expected, $families);
    }

    public function testFamiliesOfActionOnlyRoute(): void
    {
        $families = $this->resolver->families('get_list');

        $this->assertSame([], $families);
    }

    #[DataProvider('provideSectionCases')]
    public function testSection(string $routeName, string $expected): void
    {
        $section = $this->resolver->section($routeName);

        $this->assertSame($expected, $section);
    }

    #[DataProvider('provideFamilyFromVariableCases')]
    public function testFamilyFromVariable(string $variable, ?string $expected): void
    {
        $family = $this->resolver->familyFromVariable($variable);

        $this->assertSame($expected, $family);
    }

    public function testKeyJoinsFamilyAndVariable(): void
    {
        $key = $this->resolver->key('product', 'id');

        $this->assertSame('product.id', $key);
    }

    public static function provideSectionCases(): Generator
    {
        yield 'plain' => ['product_list', 'product'];
        yield 'ignored prefix' => ['api_get_order_show', 'order'];
        yield 'action first' => ['edit_user', 'user'];
        yield 'only actions' => ['api_list', 'api_list'];
        yield 'empty token' => ['_profiler', 'profiler'];
    }

    public static function provideFamilyFromVariableCases(): Generator
    {
        yield 'suffix' => ['productId', 'product'];
        yield 'camel suffix' => ['productCategoryId', 'product_category'];
        yield 'prefix' => ['idOrder', 'order'];
        yield 'plain id' => ['id', null];
        yield 'no id' => ['slug', null];
    }
}
