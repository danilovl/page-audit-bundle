<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\Helper\PageAuditPaginationHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditPaginationHelperTest extends TestCase
{
    /**
     * @param list<int|null> $expectedLinks
     */
    #[DataProvider('provideCreateBuildsLinksCases')]
    public function testCreateBuildsLinks(
        int $pageNumber,
        int $totalCount,
        int $expectedPage,
        int $expectedPageCount,
        array $expectedLinks
    ): void {
        $pagination = PageAuditPaginationHelper::create($pageNumber, 10, $totalCount);

        $this->assertSame($expectedPage, $pagination->pageNumber);
        $this->assertSame(10, $pagination->perPage);
        $this->assertSame($totalCount, $pagination->totalCount);
        $this->assertSame($expectedPageCount, $pagination->pageCount);
        $this->assertSame($expectedLinks, $pagination->links);
    }

    public function testCreateWithoutPageSize(): void
    {
        $pagination = PageAuditPaginationHelper::create(3, 0, 50);

        $this->assertSame(1, $pagination->pageNumber);
        $this->assertSame(1, $pagination->pageCount);
        $this->assertSame([1], $pagination->links);
    }

    public function testSliceReturnsPageItems(): void
    {
        $items = range(1, 25);
        $pagination = PageAuditPaginationHelper::create(2, 10, 25);

        $slice = PageAuditPaginationHelper::slice($pagination, $items);

        $this->assertSame(range(11, 20), $slice);
    }

    public function testSliceReturnsLastPartialPage(): void
    {
        $items = range(1, 25);
        $pagination = PageAuditPaginationHelper::create(3, 10, 25);

        $slice = PageAuditPaginationHelper::slice($pagination, $items);

        $this->assertSame(range(21, 25), $slice);
    }

    public function testSliceWithoutPageSize(): void
    {
        $items = ['a', 'b', 'c'];
        $pagination = PageAuditPaginationHelper::create(1, 0, 3);

        $slice = PageAuditPaginationHelper::slice($pagination, $items);

        $this->assertSame($items, $slice);
    }

    public static function provideCreateBuildsLinksCases(): Generator
    {
        yield 'empty' => [
            1,
            0,
            1,
            1,
            [1]
        ];
        yield 'single page' => [
            1,
            7,
            1,
            1,
            [1]
        ];
        yield 'exact pages' => [
            2,
            20,
            2,
            2,
            [1, 2]
        ];
        yield 'first page' => [
            1,
            100,
            1,
            10,
            [1, 2, 3, null, 10]
        ];
        yield 'near start' => [
            4,
            100,
            4,
            10,
            [1, 2, 3, 4, 5, 6, null, 10]
        ];
        yield 'middle' => [
            5,
            100,
            5,
            10,
            [1, null, 3, 4, 5, 6, 7, null, 10]
        ];
        yield 'last page' => [
            10,
            100,
            10,
            10,
            [1, null, 8, 9, 10]
        ];
        yield 'page above count' => [
            99,
            100,
            10,
            10,
            [1, null, 8, 9, 10]
        ];
        yield 'page below one' => [
            0,
            100,
            1,
            10,
            [1, 2, 3, null, 10]
        ];
        yield 'negative page' => [
            -5,
            30,
            1,
            3,
            [1, 2, 3]
        ];
        yield 'partial last page' => [
            1,
            21,
            1,
            3,
            [1, 2, 3]
        ];
    }
}
