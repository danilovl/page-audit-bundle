<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditPagination;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditPaginationTest extends TestCase
{
    #[DataProvider('provideItemRangeCases')]
    public function testItemRange(
        int $pageNumber,
        int $perPage,
        int $totalCount,
        int $expectedFirst,
        int $expectedLast
    ): void {
        $pagination = new PageAuditPagination(
            pageNumber: $pageNumber,
            perPage: $perPage,
            totalCount: $totalCount,
            pageCount: 1,
            links: []
        );

        $this->assertSame($expectedFirst, $pagination->getFirstItem());
        $this->assertSame($expectedLast, $pagination->getLastItem());
    }

    public static function provideItemRangeCases(): Generator
    {
        yield 'first page' => [1, 50, 120, 1, 50];
        yield 'middle page' => [2, 50, 120, 51, 100];
        yield 'last partial page' => [3, 50, 120, 101, 120];
        yield 'empty' => [1, 50, 0, 0, 0];
        yield 'all on one page' => [1, 0, 120, 1, 120];
        yield 'all empty' => [1, 0, 0, 0, 0];
    }
}
