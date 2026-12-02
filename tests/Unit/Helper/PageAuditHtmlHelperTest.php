<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\Helper\PageAuditHtmlHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditHtmlHelperTest extends TestCase
{
    private const string BASE_URL = 'http://localhost:8000/products';

    private const string BASE_HOST = 'localhost';

    private const string TOKEN = 'abcdefghijklmnopqrstuvwxyz012345';

    #[DataProvider('provideIsHtmlCases')]
    public function testIsHtml(string $contentType, bool $expected): void
    {
        $isHtml = PageAuditHtmlHelper::isHtml($contentType);

        $this->assertSame($expected, $isHtml);
    }

    public function testStatsCountElements(): void
    {
        $html = '<html><head><link rel="stylesheet" href="/a.css"><link rel="icon" href="/i.png"><script src="/a.js"></script><SCRIPT>x</SCRIPT></head><body><img src="/a.png"><br/><div>text</div></body></html>';

        $stats = PageAuditHtmlHelper::stats($html);

        $this->assertSame(10, $stats->elementCount);
        $this->assertSame(2, $stats->scriptCount);
        $this->assertSame(1, $stats->styleCount);
        $this->assertSame(1, $stats->imageCount);
    }

    public function testStatsOfEmptyHtml(): void
    {
        $stats = PageAuditHtmlHelper::stats('');

        $this->assertSame(0, $stats->elementCount);
        $this->assertSame(0, $stats->scriptCount);
        $this->assertSame(0, $stats->styleCount);
        $this->assertSame(0, $stats->imageCount);
    }

    public function testLinksKeepLocalPages(): void
    {
        $html = <<<'HTML'
            <a href="/products/1">One</a>
            <a href='/products/1'>Duplicate</a>
            <a href="/search?q=milk&amp;page=2">Search</a>
            <a href="http://localhost:8000/shops">Absolute</a>
            <a href="https://example.com/out">External</a>
            <a href="//cdn.example.com/x">Protocol relative</a>
            <a href="relative/path">Relative</a>
            <a href="#top">Anchor</a>
            <a href="mailto:a@example.com">Mail</a>
            <a href="JavaScript:void(0)">Script</a>
            <link href="/build/app.css">
            <a href="/files/report.pdf?v=2">Pdf</a>
            <a href="/products/2#details">Fragment</a>
            HTML;

        $links = PageAuditHtmlHelper::links($html, self::BASE_URL);

        $expected = [
            '/products/1',
            '/search?q=milk&page=2',
            '/shops',
            '/products/2'
        ];
        $this->assertSame($expected, $links);
    }

    #[DataProvider('provideLocalUrlCases')]
    public function testLocalUrl(string $href, ?string $expected): void
    {
        $url = PageAuditHtmlHelper::localUrl($href, self::BASE_HOST);

        $this->assertSame($expected, $url);
    }

    public function testPageDataCollectsUrls(): void
    {
        $html = '<div data-url="/api/items?category=5"></div><script>fetch("/api/stats?year=2024");</script><a href="https://example.com/x">x</a><img src="/logo.png">';

        $pageData = PageAuditHtmlHelper::pageData($html, self::BASE_URL);

        $this->assertSame(['/api/items?category=5', '/api/stats?year=2024'], $pageData->urls);
        $this->assertSame('5', $pageData->values->get('category'));
        $this->assertSame('2024', $pageData->values->get('year'));
    }

    public function testPageDataReadsDataAttributes(): void
    {
        $html = '<div data-product-id="42" data-filter=\'{"shopId": 7, "name": "Lidl", "flag": true}\' data-path="/products" data-empty=""></div>';

        $pageData = PageAuditHtmlHelper::pageData($html, self::BASE_URL);

        $values = $pageData->values;
        $this->assertSame('42', $values->get('productId'));
        $this->assertSame('7', $values->get('shopId'));
        $this->assertSame('Lidl', $values->get('name'));
        $this->assertFalse($values->has('flag'));
        $this->assertFalse($values->has('path'));
        $this->assertFalse($values->has('empty'));
        $this->assertFalse($values->has('filter'));
    }

    public function testPageDataDecodesEntities(): void
    {
        $html = '<div data-config="{&quot;walletId&quot;: &quot;3&quot;}" data-title="Tom &amp; Jerry"></div>';

        $pageData = PageAuditHtmlHelper::pageData($html, self::BASE_URL);

        $this->assertSame('3', $pageData->values->get('walletId'));
        $this->assertSame('Tom & Jerry', $pageData->values->get('title'));
    }

    public function testPageDataFindsCsrfTokens(): void
    {
        $token = self::TOKEN;
        $html = '<meta name="csrf-token" content="meta-token-value"><div data-csrf-token="' . $token . '" data-token="short"></div>';

        $pageData = PageAuditHtmlHelper::pageData($html, self::BASE_URL);

        $this->assertSame(['meta-token-value', $token], $pageData->csrfTokens);
        $this->assertFalse($pageData->values->has('csrfToken'));
        $this->assertSame('short', $pageData->values->get('token'));
    }

    public function testPageDataReadsSelectOptions(): void
    {
        $html = <<<'HTML'
            <select name="product[category]"><option value="">Choose</option><option value="9">Food</option></select>
            <select name="tags[items][]"><option value="t1">T1</option></select>
            <select name="unit"><option value="kg">kg</option></select>
            <select name="empty"><option value="">None</option></select>
            HTML;

        $pageData = PageAuditHtmlHelper::pageData($html, self::BASE_URL);

        $values = $pageData->values;
        $this->assertSame('9', $values->get('category'));
        $this->assertSame('9', $values->get('categoryId'));
        $this->assertSame('t1', $values->get('items'));
        $this->assertSame('t1', $values->get('itemsId'));
        $this->assertSame('kg', $values->get('unit'));
        $this->assertSame('kg', $values->get('unitId'));
        $this->assertFalse($values->has('empty'));
    }

    public function testPageDataKeepsFirstValue(): void
    {
        $html = '<div data-shop-id="1"></div><select name="shopId"><option value="2">B</option></select><a href="/x?shopId=3">x</a>';

        $pageData = PageAuditHtmlHelper::pageData($html, self::BASE_URL);

        $this->assertSame('1', $pageData->values->get('shopId'));
    }

    public function testPageDataOfEmptyHtml(): void
    {
        $pageData = PageAuditHtmlHelper::pageData('', self::BASE_URL);

        $this->assertSame([], $pageData->urls);
        $this->assertTrue($pageData->values->isEmpty());
        $this->assertSame([], $pageData->csrfTokens);
    }

    public function testJsonValuesCollectsScalars(): void
    {
        $longValue = str_repeat('a', 201);
        $data = [
            'id' => 10,
            'price' => 1.5,
            'active' => true,
            'empty' => '',
            'link' => '/products/10',
            'long' => $longValue,
            'shop' => [
                'id' => 99,
                'name' => 'Lidl'
            ],
            'items' => [
                ['productId' => 5],
                ['productId' => 6]
            ],
            '_token' => self::TOKEN,
            'nothing' => null
        ];
        $json = (string) json_encode($data);

        $values = PageAuditHtmlHelper::jsonValues($json);

        $expected = [
            'id' => '10',
            'price' => '1.5',
            'name' => 'Lidl',
            'productId' => '5'
        ];
        $this->assertSame($expected, $values->values);
    }

    public function testJsonValuesUseParentName(): void
    {
        $values = PageAuditHtmlHelper::jsonValues('{"ids": [3, 4]}');

        $this->assertSame(['ids' => '3'], $values->values);
    }

    public function testJsonValuesDecodeNestedJson(): void
    {
        $values = PageAuditHtmlHelper::jsonValues('{"payload": "{\"walletId\": 8}"}');

        $this->assertSame(['walletId' => '8'], $values->values);
    }

    public function testJsonValuesStopAtMaxDepth(): void
    {
        $json = '{"a": {"b": {"c": {"d": {"e": {"deep": 1}}}}}, "f": {"g": {"h": {"i": {"shallow": 2}}}}}';

        $values = PageAuditHtmlHelper::jsonValues($json);

        $this->assertSame(['shallow' => '2'], $values->values);
    }

    #[DataProvider('provideJsonValuesOfInvalidJsonCases')]
    public function testJsonValuesOfInvalidJson(string $json): void
    {
        $values = PageAuditHtmlHelper::jsonValues($json);

        $this->assertTrue($values->isEmpty());
    }

    public static function provideIsHtmlCases(): Generator
    {
        yield 'html' => ['text/html', true];
        yield 'html with charset' => ['text/html; charset=UTF-8', true];
        yield 'json' => ['application/json', false];
        yield 'empty' => ['', false];
    }

    public static function provideLocalUrlCases(): Generator
    {
        yield 'path' => ['/products', '/products'];
        yield 'path with query' => ['/products?page=2', '/products?page=2'];
        yield 'empty query' => ['/products?', '/products'];
        yield 'fragment' => ['/products#list', '/products'];
        yield 'trimmed' => ['  /products  ', '/products'];
        yield 'same host' => ['http://localhost/shops?a=1', '/shops?a=1'];
        yield 'same host root' => ['http://localhost', '/'];
        yield 'same host root query' => ['http://localhost?a=1', '/?a=1'];
        yield 'other host' => ['https://example.com/shops', null];
        yield 'protocol relative' => ['//localhost/shops', null];
        yield 'relative' => ['shops', null];
        yield 'anchor' => ['#top', null];
        yield 'empty' => ['', null];
        yield 'mailto' => ['mailto:a@example.com', null];
        yield 'tel' => ['TEL:+420', null];
        yield 'javascript' => ['javascript:void(0)', null];
        yield 'data' => ['data:text/plain,abc', null];
        yield 'malformed' => ['http:///products', null];
    }

    public static function provideJsonValuesOfInvalidJsonCases(): Generator
    {
        yield 'empty' => [''];
        yield 'broken' => ['{"a":'];
        yield 'scalar' => ['5'];
        yield 'string' => ['"text"'];
    }
}
