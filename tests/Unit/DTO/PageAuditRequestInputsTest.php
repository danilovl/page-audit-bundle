<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditInputFields,
    PageAuditRequestInputs
};
use PHPUnit\Framework\TestCase;

class PageAuditRequestInputsTest extends TestCase
{
    public function testEmptyWithoutFields(): void
    {
        $inputs = new PageAuditRequestInputs;

        $this->assertTrue($inputs->isEmpty());
    }

    public function testNotEmptyWithQuery(): void
    {
        $queryData = [
            'page' => ['1']
        ];
        $query = new PageAuditInputFields($queryData);
        $inputs = new PageAuditRequestInputs(query: $query);

        $this->assertFalse($inputs->isEmpty());
    }

    public function testNotEmptyWithBody(): void
    {
        $body = new PageAuditInputFields(['name' => []]);
        $inputs = new PageAuditRequestInputs(body: $body);

        $this->assertFalse($inputs->isEmpty());
    }

    public function testTypeDefaultsToString(): void
    {
        $inputs = new PageAuditRequestInputs(types: ['page' => PageAuditRequestInputs::TYPE_INT]);

        $this->assertSame('int', $inputs->type('page'));
        $this->assertSame('string', $inputs->type('search'));
    }

    public function testIsNullable(): void
    {
        $inputs = new PageAuditRequestInputs(nullable: ['date']);

        $this->assertTrue($inputs->isNullable('date'));
        $this->assertFalse($inputs->isNullable('page'));
    }
}
