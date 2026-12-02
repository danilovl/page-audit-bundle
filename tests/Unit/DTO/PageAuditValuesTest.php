<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditValues;
use PHPUnit\Framework\TestCase;

class PageAuditValuesTest extends TestCase
{
    public function testGetAndHas(): void
    {
        $values = new PageAuditValues(['id' => '5', 'empty' => '']);

        $this->assertSame('5', $values->get('id'));
        $this->assertNull($values->get('slug'));
        $this->assertTrue($values->has('empty'));
        $this->assertFalse($values->has('slug'));
    }

    public function testWithReturnsNewInstance(): void
    {
        $values = new PageAuditValues(['id' => '5']);

        $changed = $values->with('id', '6');

        $this->assertSame('5', $values->get('id'));
        $this->assertSame('6', $changed->get('id'));
    }

    public function testWithoutRemovesValue(): void
    {
        $values = new PageAuditValues(['id' => '5', 'slug' => 'milk']);

        $changed = $values->without('id');

        $this->assertTrue($values->has('id'));
        $this->assertSame(['slug' => 'milk'], $changed->values);
    }

    public function testMergePrefersOther(): void
    {
        $values = new PageAuditValues(['id' => '5', 'slug' => 'milk']);
        $other = new PageAuditValues(['id' => '6']);

        $merged = $values->merge($other);

        $this->assertSame(['id' => '6', 'slug' => 'milk'], $merged->values);
    }

    public function testIsEmpty(): void
    {
        $empty = new PageAuditValues;
        $filled = $empty->with('id', '1');

        $this->assertTrue($empty->isEmpty());
        $this->assertFalse($filled->isEmpty());
    }

    public function testToQueryEncodesValues(): void
    {
        $values = new PageAuditValues(['search' => 'milk & bread', 'page' => '2']);

        $this->assertSame('search=milk+%26+bread&page=2', $values->toQuery());
    }
}
