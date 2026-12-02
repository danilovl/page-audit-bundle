<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditException,
    PageAuditIssue,
    PageAuditPage,
    PageAuditQuery,
    PageAuditQueueItem,
    PageAuditResponse,
    PageAuditServerMetrics,
    PageAuditSettings
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Factory\PageAuditPageFactory;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditSettingsTrait;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditPageFactoryTest extends TestCase
{
    use PageAuditSettingsTrait;

    private const string HTML = 'text/html; charset=UTF-8';

    private const string JSON = 'application/json';

    private PageAuditSettings $settings;

    private PageAuditPageFactory $factory;

    protected function setUp(): void
    {
        $this->settings = $this->createSettings();
        $this->factory = new PageAuditPageFactory($this->settings);
    }

    public function testGoodHtmlPage(): void
    {
        $body = '<html><head><link rel="stylesheet" href="/a.css"><script src="/a.js"></script></head><body><img src="/a.png"></body></html>';
        $item = $this->createItem(referer: '/home');
        $response = $this->createResponse(body: $body);
        $metrics = $this->createMetrics(route: 'product_list');

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame(PageAuditGrade::GOOD, $page->grade);
        $this->assertSame([], $page->issues);
        $this->assertSame(7, $page->index);
        $this->assertSame('/products', $page->url);
        $this->assertSame('product_list', $page->route);
        $this->assertSame(PageAuditPageType::PAGE, $page->type);
        $this->assertSame(PageAuditUrlSource::ROUTE, $page->source);
        $this->assertSame('GET', $page->method);
        $this->assertSame(200, $page->statusCode);
        $this->assertSame(strlen($body), $page->sizeBytes);
        $this->assertGreaterThan(0, $page->gzipSizeBytes);
        $this->assertSame(6, $page->elementCount);
        $this->assertSame(1, $page->scriptCount);
        $this->assertSame(1, $page->styleCount);
        $this->assertSame(1, $page->imageCount);
        $this->assertTrue($page->hasMetrics);
        $this->assertSame(40.0, $page->serverMs);
        $this->assertSame(10.0, $page->bootMs);
        $this->assertSame(20.0, $page->controllerMs);
        $this->assertSame('/home', $page->referer);
        $this->assertNull($page->requestBody);
        $this->assertNull($page->responseExcerpt);
        $this->assertNull($page->errorMessage);
    }

    public function testRequestErrorIsOnlyIssue(): void
    {
        $item = $this->createItem();
        $response = $this->createResponse(statusCode: 0, totalMs: 5_000.0, error: 'Connection refused');

        $page = $this->createPage($item, $response, null);

        $this->assertSame(PageAuditGrade::CRITICAL, $page->grade);
        $this->assertCount(1, $page->issues);
        $this->assertSame(PageAuditIssueType::REQUEST_FAILED, $page->issues[0]->type);
        $this->assertSame('Connection refused', $page->issues[0]->value);
        $this->assertSame('Connection refused', $page->errorMessage);
        $this->assertSame('Connection refused', $page->error);
    }

    public function testMissingMetricsIsWarning(): void
    {
        $item = $this->createItem();
        $response = $this->createResponse();

        $page = $this->createPage($item, $response, null);

        $this->assertSame(PageAuditGrade::WARNING, $page->grade);
        $this->assertSame([PageAuditIssueType::NO_METRICS], $this->issueTypes($page));
        $this->assertFalse($page->hasMetrics);
        $this->assertSame('product_list', $page->route);
        $this->assertSame(0, $page->queryCount);
        $this->assertSame(0.0, $page->serverMs);
    }

    public function testServerErrorUsesHtmlTitle(): void
    {
        $item = $this->createItem();
        $body = "<html><head><title>\n  Server &amp;   Error\n</title></head></html>";
        $response = $this->createResponse(statusCode: 500, body: $body);
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame(PageAuditGrade::CRITICAL, $page->grade);
        $this->assertSame([PageAuditIssueType::STATUS], $this->issueTypes($page));
        $this->assertSame('500', $page->issues[0]->value);
        $this->assertSame('Server & Error', $page->errorMessage);
        $this->assertNull($page->responseExcerpt);
    }

    public function testJsonErrorOfReadRequest(): void
    {
        $item = $this->createItem();
        $body = '{"message":"Product not found"}';
        $response = $this->createResponse(statusCode: 404, contentType: self::JSON, body: $body);
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame('Product not found', $page->errorMessage);
        $this->assertSame($body, $page->responseExcerpt);
    }

    public function testErrorWithoutTitleHasNoMessage(): void
    {
        $item = $this->createItem();
        $response = $this->createResponse(statusCode: 403, body: '<p>Denied</p>');
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $this->assertNull($page->errorMessage);
    }

    public function testExceptionMessageHasPriority(): void
    {
        $item = $this->createItem();
        $response = $this->createResponse(statusCode: 500, error: 'Transport error');
        $exception = new PageAuditException(
            class: 'App\Service\BrokenException',
            message: 'Boom',
            file: 'src/Service/Broken.php',
            line: 10
        );
        $metrics = $this->createMetrics(exception: $exception);

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame('BrokenException: Boom', $page->errorMessage);
    }

    public function testPostRejectionIsValidation(): void
    {
        $item = $this->createItem(method: 'POST', body: 'name=');
        $body = '<form><div class="invalid-feedback">Name &amp; title required</div><span class="form-error-message"><b>Name &amp; title required</b></span><p class="error-message">Too short</p></form>';
        $response = $this->createResponse(statusCode: 422, body: $body);
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame(PageAuditGrade::WARNING, $page->grade);
        $this->assertSame([PageAuditIssueType::VALIDATION_FAILED], $this->issueTypes($page));
        $this->assertSame('422', $page->issues[0]->value);
        $this->assertSame("Name & title required\nToo short", $page->responseExcerpt);
    }

    public function testHtmlFormErrorWithOkStatus(): void
    {
        $item = $this->createItem(method: 'POST');
        $body = '<input class="form-control is-invalid" name="name">';
        $response = $this->createResponse(body: $body);
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame([PageAuditIssueType::VALIDATION_FAILED], $this->issueTypes($page));
        $this->assertSame('200', $page->issues[0]->value);
        $this->assertNull($page->responseExcerpt);
    }

    public function testServerFormErrorsAreExcerpt(): void
    {
        $item = $this->createItem(method: 'POST');
        $response = $this->createResponse(statusCode: 302);
        $metrics = $this->createMetrics(formErrors: ['name: required', 'price: invalid']);

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame([PageAuditIssueType::VALIDATION_FAILED], $this->issueTypes($page));
        $this->assertSame("name: required\nprice: invalid", $page->responseExcerpt);
    }

    public function testWriteJsonResponseIsExcerpt(): void
    {
        $item = $this->createItem(method: 'PATCH', body: '{"name":"a&b"}', contentType: self::JSON);
        $response = $this->createResponse(contentType: self::JSON, body: '{"id":1}');
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame([], $page->issues);
        $this->assertSame('{"id":1}', $page->responseExcerpt);
        $this->assertSame('{"name":"a&b"}', $page->requestBody);
    }

    public function testFormBodyIsDecoded(): void
    {
        $item = $this->createItem(method: 'POST', body: 'name=Apple%20pie&price=10');
        $response = $this->createResponse(statusCode: 302, body: '');
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame("name=Apple pie\nprice=10", $page->requestBody);
        $this->assertNull($page->responseExcerpt);
    }

    public function testExternalCallsAreWarning(): void
    {
        $item = $this->createItem();
        $response = $this->createResponse();
        $metrics = $this->createMetrics(externalCalls: ['GET https://a.test', 'GET https://b.test']);

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame([PageAuditIssueType::EXTERNAL_HTTP], $this->issueTypes($page));
        $this->assertSame('2', $page->issues[0]->value);
        $this->assertSame(PageAuditGrade::WARNING, $page->grade);
    }

    public function testGetWritingDataIsWarning(): void
    {
        $item = $this->createItem();
        $response = $this->createResponse();
        $queries = [
            new PageAuditQuery('UPDATE product SET viewed = ? WHERE id = ?', 2, 1.0, 0.5),
            new PageAuditQuery('INSERT INTO sessions (id) VALUES (?)', 1, 1.0, 1.0),
            new PageAuditQuery('SELECT * FROM product', 1, 1.0, 1.0)
        ];
        $metrics = $this->createMetrics(queryCount: 4, queries: $queries);

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame([PageAuditIssueType::WRITE_ON_READ], $this->issueTypes($page));
        $this->assertSame('2', $page->issues[0]->value);
    }

    public function testPostWritingDataIsFine(): void
    {
        $item = $this->createItem(method: 'POST');
        $response = $this->createResponse(statusCode: 302);
        $queries = [
            new PageAuditQuery('INSERT INTO product (name) VALUES (?)', 1, 1.0, 1.0)
        ];
        $metrics = $this->createMetrics(queryCount: 1, queries: $queries);

        $page = $this->createPage($item, $response, $metrics);

        $this->assertSame([], $page->issues);
    }

    #[DataProvider('provideSlowResponseCases')]
    public function testSlowResponse(
        float $totalMs,
        PageAuditGrade $grade,
        string $value,
        string $limit
    ): void {
        $item = $this->createItem();
        $response = $this->createResponse(totalMs: $totalMs);
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $issue = $this->findIssue($page, PageAuditIssueType::SLOW_RESPONSE);
        $this->assertSame($grade, $issue->grade);
        $this->assertSame($value, $issue->value);
        $this->assertSame($limit, $issue->limit);
        $this->assertSame($grade, $page->grade);
    }

    public function testDatabaseIssues(): void
    {
        $item = $this->createItem();
        $response = $this->createResponse();
        $queries = [
            new PageAuditQuery('SELECT * FROM product WHERE id = ?', 6, 30.0, 150.0),
            new PageAuditQuery('SELECT * FROM category', 1, 10.0, 10.0)
        ];
        $metrics = $this->createMetrics(queryCount: 150, queryTimeMs: 300.0, queries: $queries);

        $page = $this->createPage($item, $response, $metrics);

        $manyQueries = $this->findIssue($page, PageAuditIssueType::MANY_QUERIES);
        $repeated = $this->findIssue($page, PageAuditIssueType::REPEATED_QUERIES);
        $slowDatabase = $this->findIssue($page, PageAuditIssueType::SLOW_DATABASE);
        $slowQuery = $this->findIssue($page, PageAuditIssueType::SLOW_QUERY);

        $this->assertSame(PageAuditGrade::CRITICAL, $manyQueries->grade);
        $this->assertSame('150', $manyQueries->value);
        $this->assertSame('100', $manyQueries->limit);
        $this->assertSame(PageAuditGrade::WARNING, $repeated->grade);
        $this->assertSame('6×', $repeated->value);
        $this->assertSame('5×', $repeated->limit);
        $this->assertSame(PageAuditGrade::WARNING, $slowDatabase->grade);
        $this->assertSame(PageAuditGrade::WARNING, $slowQuery->grade);
        $this->assertSame('150 ms', $slowQuery->value);
        $this->assertSame(PageAuditGrade::CRITICAL, $page->grade);
        $this->assertSame(5, $page->repeatedQueryCount);
        $this->assertSame(6, $page->maxQueryRepeat);
        $this->assertSame(150.0, $page->slowestQueryMs);
    }

    public function testMemoryAndSizeIssues(): void
    {
        $item = $this->createItem();
        $body = str_repeat('a', 600 * 1_024);
        $response = $this->createResponse(contentType: 'text/plain', body: $body);
        $metrics = $this->createMetrics(memoryPeakBytes: 100 * 1_048_576);

        $page = $this->createPage($item, $response, $metrics);

        $memory = $this->findIssue($page, PageAuditIssueType::HIGH_MEMORY);
        $size = $this->findIssue($page, PageAuditIssueType::LARGE_RESPONSE);
        $this->assertSame(PageAuditGrade::CRITICAL, $memory->grade);
        $this->assertSame('100.0 MB', $memory->value);
        $this->assertSame('96.0 MB', $memory->limit);
        $this->assertSame(PageAuditGrade::WARNING, $size->grade);
        $this->assertSame('600.0 KB', $size->value);
        $this->assertSame(0, $page->elementCount);
    }

    public function testLargeDomIsWarning(): void
    {
        $item = $this->createItem();
        $body = str_repeat('<i></i>', 3_000);
        $response = $this->createResponse(body: $body);
        $metrics = $this->createMetrics();

        $page = $this->createPage($item, $response, $metrics);

        $issue = $this->findIssue($page, PageAuditIssueType::LARGE_DOM);
        $this->assertSame(PageAuditGrade::WARNING, $issue->grade);
        $this->assertSame('3 000', $issue->value);
    }

    public static function provideSlowResponseCases(): Generator
    {
        yield 'warning' => [600.0, PageAuditGrade::WARNING, '600 ms', '500 ms'];
        yield 'warning edge' => [500.0, PageAuditGrade::WARNING, '500 ms', '500 ms'];
        yield 'critical' => [2_000.0, PageAuditGrade::CRITICAL, '2 000 ms', '1 500 ms'];
    }

    private function createPage(
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics
    ): PageAuditPage {
        return $this->factory->create(7, $item, $response, $metrics, $this->settings->thresholds);
    }

    private function createItem(
        string $method = 'GET',
        ?string $body = null,
        ?string $contentType = null,
        ?string $referer = null
    ): PageAuditQueueItem {
        return new PageAuditQueueItem(
            url: '/products',
            route: 'product_list',
            type: PageAuditPageType::PAGE,
            source: PageAuditUrlSource::ROUTE,
            method: $method,
            body: $body,
            contentType: $contentType,
            referer: $referer
        );
    }

    private function createResponse(
        int $statusCode = 200,
        string $contentType = self::HTML,
        string $body = '<html></html>',
        float $totalMs = 100.0,
        ?string $error = null
    ): PageAuditResponse {
        return new PageAuditResponse(
            statusCode: $statusCode,
            contentType: $contentType,
            location: null,
            setCookies: [],
            body: $body,
            totalMs: $totalMs,
            ttfbMs: $totalMs,
            error: $error
        );
    }

    /**
     * @param list<PageAuditQuery> $queries
     * @param list<string> $formErrors
     * @param list<string> $externalCalls
     */
    private function createMetrics(
        ?string $route = null,
        int $queryCount = 0,
        float $queryTimeMs = 0.0,
        array $queries = [],
        int $memoryPeakBytes = 1_024,
        array $formErrors = [],
        array $externalCalls = [],
        ?PageAuditException $exception = null
    ): PageAuditServerMetrics {
        return new PageAuditServerMetrics(
            route: $route,
            controller: null,
            totalMs: 40.0,
            bootMs: 10.0,
            beforeControllerMs: 10.0,
            controllerMs: 20.0,
            memoryPeakBytes: $memoryPeakBytes,
            queryCount: $queryCount,
            queryTimeMs: $queryTimeMs,
            queries: $queries,
            formErrors: $formErrors,
            externalCalls: $externalCalls,
            exception: $exception
        );
    }

    /**
     * @return list<PageAuditIssueType>
     */
    private function issueTypes(PageAuditPage $page): array
    {
        return array_map(static fn (PageAuditIssue $issue): PageAuditIssueType => $issue->type, $page->issues);
    }

    private function findIssue(PageAuditPage $page, PageAuditIssueType $type): PageAuditIssue
    {
        foreach ($page->issues as $issue) {
            if ($issue->type === $type) {
                return $issue;
            }
        }

        $this->fail('Issue was not found.');
    }
}
