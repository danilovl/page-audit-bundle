<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditQueueItem,
    PageAuditValues
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditUrlSource
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditQueueItemTest extends TestCase
{
    public function testIsRead(): void
    {
        $getItem = $this->createItem();
        $postItem = $this->createItem(method: 'POST');

        $this->assertTrue($getItem->isRead());
        $this->assertFalse($postItem->isRead());
    }

    #[DataProvider('provideIsJsonCases')]
    public function testIsJson(?string $contentType, bool $expected): void
    {
        $item = $this->createItem(contentType: $contentType);

        $this->assertSame($expected, $item->isJson());
    }

    public function testWithAttemptChangesUrl(): void
    {
        $item = $this->createItem();

        $changed = $item->withAttempt('/products?page=2', 3);

        $this->assertSame('/products?page=2', $changed->url);
        $this->assertSame(3, $changed->attempt);
        $this->assertSame(1, $changed->fixAttempt);
        $this->assertFalse($changed->isQueryFilled);
        $this->assertSameExceptChanged($item, $changed);
    }

    public function testWithFilledQueryMarksItem(): void
    {
        $item = $this->createItem();

        $changed = $item->withFilledQuery('/products?currency=CZK');

        $this->assertSame('/products?currency=CZK', $changed->url);
        $this->assertTrue($changed->isQueryFilled);
        $this->assertSame(2, $changed->attempt);
        $this->assertSame(1, $changed->fixAttempt);
        $this->assertSameExceptChanged($item, $changed);
    }

    public function testWithBodyChangesBody(): void
    {
        $item = $this->createItem();

        $changed = $item->withBody('{"name":"Milk"}', 2);

        $this->assertSame('/products', $changed->url);
        $this->assertSame('{"name":"Milk"}', $changed->body);
        $this->assertSame(2, $changed->fixAttempt);
        $this->assertSame(2, $changed->attempt);
        $this->assertFalse($changed->isQueryFilled);
        $this->assertSame($item->files, $changed->files);
        $this->assertSame('application/json', $changed->contentType);
        $this->assertTrue($changed->isBearer);
        $this->assertTrue($changed->isDatabaseUrl);
    }

    public static function provideIsJsonCases(): Generator
    {
        yield 'json' => ['application/json', true];
        yield 'ld json' => ['application/ld+json; charset=utf-8', true];
        yield 'form' => ['application/x-www-form-urlencoded', false];
        yield 'none' => [null, false];
    }

    private function assertSameExceptChanged(PageAuditQueueItem $item, PageAuditQueueItem $changed): void
    {
        $this->assertSame($item->route, $changed->route);
        $this->assertSame($item->type, $changed->type);
        $this->assertSame($item->source, $changed->source);
        $this->assertSame($item->method, $changed->method);
        $this->assertSame($item->body, $changed->body);
        $this->assertSame($item->contentType, $changed->contentType);
        $this->assertSame($item->referer, $changed->referer);
        $this->assertSame($item->files, $changed->files);
        $this->assertSame($item->isBearer, $changed->isBearer);
        $this->assertSame($item->isDatabaseUrl, $changed->isDatabaseUrl);
    }

    private function createItem(string $method = 'GET', ?string $contentType = 'application/json'): PageAuditQueueItem
    {
        $files = new PageAuditValues(['file' => 'a.csv']);

        return new PageAuditQueueItem(
            url: '/products',
            route: 'product_list',
            type: PageAuditPageType::API,
            source: PageAuditUrlSource::OPENAPI,
            method: $method,
            body: '{}',
            contentType: $contentType,
            attempt: 2,
            referer: '/',
            files: $files,
            isBearer: true,
            fixAttempt: 1,
            isDatabaseUrl: true
        );
    }
}
