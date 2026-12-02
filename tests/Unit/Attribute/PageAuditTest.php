<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Attribute;

use Attribute;
use Danilovl\PageAuditBundle\Attribute\PageAudit;
use Danilovl\PageAuditBundle\Tests\Unit\Attribute\Fixture\PageAuditTestController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class PageAuditTest extends TestCase
{
    public function testDefaultsAreEmpty(): void
    {
        $pageAudit = new PageAudit;

        $this->assertSame([], $pageAudit->params);
        $this->assertSame([], $pageAudit->query);
        $this->assertSame([], $pageAudit->form);
        $this->assertSame([], $pageAudit->json);
        $this->assertSame([], $pageAudit->files);
        $this->assertNull($pageAudit->method);
        $this->assertNull($pageAudit->formId);
        $this->assertFalse($pageAudit->bearer);
        $this->assertFalse($pageAudit->skip);
    }

    public function testReadFromControllerMethod(): void
    {
        $method = new ReflectionMethod(PageAuditTestController::class, 'create');
        $attributes = $method->getAttributes(PageAudit::class);

        $this->assertCount(1, $attributes);
        $pageAudit = $attributes[0]->newInstance();
        $this->assertSame(['id' => '{sql:SELECT id FROM product LIMIT 1}'], $pageAudit->params);
        $this->assertSame(['page' => '2'], $pageAudit->query);
        $this->assertSame(['name' => 'Milk'], $pageAudit->form);
        $expectedJson = [
            'items' => [1, 2]
        ];
        $this->assertSame($expectedJson, $pageAudit->json);
        $this->assertSame(['image' => 'image.png'], $pageAudit->files);
        $this->assertSame('POST', $pageAudit->method);
        $this->assertSame('product_form', $pageAudit->formId);
        $this->assertTrue($pageAudit->bearer);
        $this->assertFalse($pageAudit->skip);
    }

    public function testReadFromControllerClass(): void
    {
        $class = new ReflectionClass(PageAuditTestController::class);
        $attributes = $class->getAttributes(PageAudit::class);

        $this->assertCount(1, $attributes);
        $pageAudit = $attributes[0]->newInstance();
        $this->assertTrue($pageAudit->skip);
    }

    public function testTargetsClassAndMethod(): void
    {
        $class = new ReflectionClass(PageAudit::class);
        $attributes = $class->getAttributes(Attribute::class);

        $this->assertCount(1, $attributes);
        $attribute = $attributes[0]->newInstance();
        $expectedFlags = Attribute::TARGET_CLASS | Attribute::TARGET_METHOD;
        $this->assertSame($expectedFlags, $attribute->flags);
    }
}
