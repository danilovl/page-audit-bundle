<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\DTO\PageAuditRun;
use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

class PageAuditReportPageTest extends PageAuditWebTestCase
{
    private const string PAGE_LINK_SELECTOR = '#pages tbody a.pa-url';

    private const string GROUP_LINK_SELECTOR = '#pages tbody td.pa-group-cell > a.pa-url';

    public function testRendersReport(): void
    {
        $run = $this->sampleRun();

        $crawler = $this->requestReport($run, '');

        $this->assertResponseIsSuccessful();
        $urls = $this->sortedTexts($crawler, self::PAGE_LINK_SELECTOR);
        $expectedUrls = ['/api/products', '/broken', '/products', '/products/new'];
        $this->assertSame($expectedUrls, $urls);
        $deleteSelector = 'form[action="/page-audit/' . $run->id . '/delete"]';
        $deleteForms = $crawler->filter($deleteSelector);
        $this->assertCount(1, $deleteForms);
        $requestSelector = 'a[href="/page-audit/' . $run->id . '/pages/0"]';
        $requestLinks = $crawler->filter($requestSelector);
        $this->assertGreaterThan(0, $requestLinks->count());
    }

    public function testActiveRunPollsStatus(): void
    {
        $pages = $this->samplePages();
        $run = $this->createRun(PageAuditRunStatus::RUNNING, $pages);

        $crawler = $this->requestReport($run, '');

        $statusUrl = $crawler->filter('[data-page-audit-status]')->attr('data-page-audit-status');
        $expectedStatusUrl = '/page-audit/' . $run->id . '/status';
        $this->assertSame($expectedStatusUrl, $statusUrl);
        $tickUrl = $crawler->filter('[data-page-audit-tick]')->attr('data-page-audit-tick');
        $expectedTickUrl = '/page-audit/' . $run->id . '/tick';
        $this->assertSame($expectedTickUrl, $tickUrl);
    }

    /**
     * @param list<string> $expectedUrls
     */
    #[DataProvider('provideFiltersPagesCases')]
    public function testFiltersPages(string $query, array $expectedUrls): void
    {
        $run = $this->sampleRun();

        $crawler = $this->requestReport($run, $query);

        $this->assertResponseIsSuccessful();
        $urls = $this->sortedTexts($crawler, self::PAGE_LINK_SELECTOR);
        $this->assertSame($expectedUrls, $urls);
    }

    /**
     * @param list<string> $expectedLabels
     */
    #[DataProvider('provideGroupsPagesCases')]
    public function testGroupsPages(string $query, array $expectedLabels): void
    {
        $run = $this->sampleRun();

        $crawler = $this->requestReport($run, $query);

        $this->assertResponseIsSuccessful();
        $labels = $this->sortedTexts($crawler, self::GROUP_LINK_SELECTOR);
        $this->assertSame($expectedLabels, $labels);
    }

    public function testShowsEmptyResult(): void
    {
        $run = $this->sampleRun();

        $crawler = $this->requestReport($run, 'search=missing');

        $this->assertResponseIsSuccessful();
        $emptyCell = $crawler->filter('#pages tbody td.pa-empty');
        $this->assertCount(1, $emptyCell);
    }

    #[DataProvider('providePaginatesPagesCases')]
    public function testPaginatesPages(
        string $query,
        int $expectedRows,
        bool $hasPagination
    ): void
    {
        $pages = [];
        for ($index = 0; $index < 30; $index++) {
            $url = '/products/' . $index;
            $pages[] = $this->createPage(index: $index, url: $url, route: 'product_show');
        }

        $run = $this->createRun(pages: $pages);

        $crawler = $this->requestReport($run, $query);

        $this->assertResponseIsSuccessful();
        $rows = $crawler->filter(self::PAGE_LINK_SELECTOR);
        $this->assertCount($expectedRows, $rows);
        $navigation = $crawler->filter('nav.pa-pagination');
        $this->assertSame($hasPagination, $navigation->count() === 1);
    }

    #[DataProvider('provideRejectsInvalidQueryCases')]
    public function testRejectsInvalidQuery(string $query): void
    {
        $run = $this->sampleRun();

        $this->requestReport($run, $query);

        $this->assertResponseStatusCodeSame(400);
    }

    public function testUnknownRunIsNotFound(): void
    {
        $this->loginAdmin();

        $this->client->request('GET', '/page-audit/0123456789abcdef01234567');

        $this->assertResponseStatusCodeSame(404);
    }

    public static function provideFiltersPagesCases(): Generator
    {
        yield 'no filter' => [
            '',
            ['/api/products', '/broken', '/products', '/products/new']
        ];
        yield 'type api' => [
            'type=api',
            ['/api/products']
        ];
        yield 'type page' => [
            'type=page',
            ['/broken', '/products', '/products/new']
        ];
        yield 'grade critical' => [
            'grade=critical',
            ['/broken']
        ];
        yield 'unknown grade is ignored' => [
            'grade=bad',
            ['/api/products', '/broken', '/products', '/products/new']
        ];
        yield 'issue many queries' => [
            'issue=many_queries',
            ['/api/products']
        ];
        yield 'status 3xx' => [
            'status=3xx',
            ['/products/new']
        ];
        yield 'status 5xx' => [
            'status=5xx',
            ['/broken']
        ];
        yield 'method in lower case' => [
            'method=post',
            ['/products/new']
        ];
        yield 'search' => [
            'search=api',
            ['/api/products']
        ];
        yield 'route' => [
            'route=product_list',
            ['/products']
        ];
        yield 'section' => [
            'section=product',
            ['/api/products', '/products', '/products/new']
        ];
        yield 'time range' => [
            'time_from=200&time_to=900',
            ['/api/products', '/products/new']
        ];
        yield 'time from' => [
            'time_from=500',
            ['/api/products']
        ];
        yield 'combined' => [
            'type=page&grade=good&method=GET',
            ['/products']
        ];
    }

    public static function provideGroupsPagesCases(): Generator
    {
        yield 'routes' => [
            'view=routes',
            ['api_product_list', 'broken', 'product_list', 'product_new']
        ];
        yield 'sections' => [
            'view=sections',
            ['broken', 'product']
        ];
        yield 'routes of section' => [
            'view=routes&section=product',
            ['api_product_list', 'product_list', 'product_new']
        ];
        yield 'sections of api' => [
            'view=sections&type=api',
            ['product']
        ];
    }

    public static function providePaginatesPagesCases(): Generator
    {
        yield 'default limit' => ['', 30, false];
        yield 'first page of 25' => ['limit=25', 25, true];
        yield 'second page of 25' => ['limit=25&p=2', 5, true];
        yield 'unknown limit uses default' => ['limit=13', 30, false];
        yield 'all' => ['limit=0', 30, false];
    }

    public static function provideRejectsInvalidQueryCases(): Generator
    {
        yield 'page number' => ['p=abc'];
        yield 'limit' => ['limit=abc'];
        yield 'time from' => ['time_from=abc'];
    }

    private function sampleRun(): PageAuditRun
    {
        $pages = $this->samplePages();

        return $this->createRun(pages: $pages);
    }

    private function requestReport(PageAuditRun $run, string $query): Crawler
    {
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id;

        if ($query !== '') {
            $url .= '?' . $query;
        }

        return $this->client->request('GET', $url);
    }

    /**
     * @return list<string>
     */
    private function sortedTexts(Crawler $crawler, string $selector): array
    {
        $texts = $crawler->filter($selector)->each(static fn (Crawler $node): string => $node->text());
        sort($texts);

        return $texts;
    }
}
