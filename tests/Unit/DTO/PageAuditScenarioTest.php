<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\Attribute\PageAudit;
use Danilovl\PageAuditBundle\DTO\PageAuditScenario;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditScenarioTest extends TestCase
{
    public function testFromAttributeCopiesValues(): void
    {
        $attribute = new PageAudit(
            params: ['id' => '1'],
            query: ['page' => '2'],
            form: ['name' => 'Milk'],
            json: ['amount' => 5],
            files: ['file' => 'a.csv'],
            method: 'post',
            formId: 'product',
            bearer: true,
            skip: true
        );

        $scenario = PageAuditScenario::fromAttribute('product_new', $attribute);

        $this->assertSame('product_new', $scenario->route);
        $this->assertSame(['id' => '1'], $scenario->params);
        $this->assertSame(['page' => '2'], $scenario->query);
        $this->assertSame(['name' => 'Milk'], $scenario->form);
        $this->assertSame(['amount' => 5], $scenario->json);
        $this->assertSame(['file' => 'a.csv'], $scenario->files);
        $this->assertSame('POST', $scenario->method);
        $this->assertSame('product', $scenario->formId);
        $this->assertTrue($scenario->isBearer);
        $this->assertTrue($scenario->isSkipped);
    }

    public function testFromAttributeKeepsNullMethod(): void
    {
        $attribute = new PageAudit;

        $scenario = PageAuditScenario::fromAttribute('product_list', $attribute);

        $this->assertNull($scenario->method);
        $this->assertFalse($scenario->isBearer);
        $this->assertFalse($scenario->isSkipped);
    }

    #[DataProvider('provideHasBodyCases')]
    public function testHasBody(PageAuditScenario $scenario, bool $expected): void
    {
        $this->assertSame($expected, $scenario->hasBody());
    }

    public static function provideHasBodyCases(): Generator
    {
        yield 'empty' => [
            new PageAuditScenario(route: 'a', params: ['id' => '1'], query: ['p' => '1']),
            false
        ];
        yield 'form' => [
            new PageAuditScenario(route: 'a', form: ['name' => 'Milk']),
            true
        ];
        yield 'json' => [
            new PageAuditScenario(route: 'a', json: ['name' => 'Milk']),
            true
        ];
        yield 'files' => [
            new PageAuditScenario(route: 'a', files: ['file' => 'a.csv']),
            true
        ];
    }
}
