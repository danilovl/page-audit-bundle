<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditInputFields;
use PHPUnit\Framework\TestCase;

class PageAuditInputFieldsTest extends TestCase
{
    public function testHasAndCandidates(): void
    {
        $fieldsData = [
            'page' => ['1', '2'],
            'search' => []
        ];
        $fields = new PageAuditInputFields($fieldsData);

        $this->assertTrue($fields->has('page'));
        $this->assertTrue($fields->has('search'));
        $this->assertFalse($fields->has('limit'));
        $this->assertSame(['1', '2'], $fields->candidates('page'));
        $this->assertSame([], $fields->candidates('limit'));
    }

    public function testWithReturnsNewInstance(): void
    {
        $fieldsData = [
            'page' => ['1']
        ];
        $fields = new PageAuditInputFields($fieldsData);

        $changed = $fields->with('page', ['5']);

        $this->assertSame(['1'], $fields->candidates('page'));
        $this->assertSame(['5'], $changed->candidates('page'));
    }

    public function testMergePrefersOther(): void
    {
        $fieldsData = [
            'page' => ['1'],
            'sort' => ['name']
        ];
        $fields = new PageAuditInputFields($fieldsData);
        $otherData = [
            'page' => ['2'],
            'limit' => ['10']
        ];
        $other = new PageAuditInputFields($otherData);

        $merged = $fields->merge($other);

        $expected = [
            'page' => ['2'],
            'sort' => ['name'],
            'limit' => ['10']
        ];
        $this->assertSame($expected, $merged->fields);
    }

    public function testIsEmpty(): void
    {
        $empty = new PageAuditInputFields;
        $filled = $empty->with('page', []);

        $this->assertTrue($empty->isEmpty());
        $this->assertFalse($filled->isEmpty());
    }
}
