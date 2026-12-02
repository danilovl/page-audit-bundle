<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;
use Symfony\Component\DomCrawler\Crawler;

class PageAuditListPageTest extends PageAuditWebTestCase
{
    public function testRendersNewAuditForm(): void
    {
        $this->loginAdmin();

        $crawler = $this->client->request('GET', '/page-audit/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Page audit');
        $startForm = $crawler->filter('form#page-audit-start-form');
        $this->assertCount(1, $startForm);
        $formAction = $startForm->attr('action');
        $this->assertSame('/page-audit/start', $formAction);
        $sourceOptions = $crawler->filter('select[name="source_database"] option');
        $this->assertGreaterThan(0, $sourceOptions->count());
        $this->assertSelectorExists('select[name="run_as"]');
        $this->assertSelectorExists('select[name="concurrency"]');
    }

    public function testRendersChecksPanel(): void
    {
        $this->loginAdmin();

        $crawler = $this->client->request('GET', '/page-audit/');

        $this->assertSelectorTextContains('.pa-launch__summary-title', 'Checks');
        $items = $crawler->filter('ul.pa-preflight li.pa-preflight__item');
        $this->assertCount(3, $items);
        $tags = $items->filter('.pa-preflight__tag')->each(static fn (Crawler $node): string => $node->text());
        $this->assertSame(['required', 'required', 'optional'], $tags);
    }

    public function testShowsEmptyRunsTable(): void
    {
        $this->loginAdmin();

        $crawler = $this->client->request('GET', '/page-audit/');

        $this->assertSelectorTextContains('[data-page-audit-runs] .pa-empty', 'No audits yet');
        $rows = $crawler->filter('tr[data-page-audit-run]');
        $this->assertCount(0, $rows);
    }

    public function testListsRuns(): void
    {
        $pages = $this->samplePages();
        $finishedRun = $this->createRun(PageAuditRunStatus::FINISHED, $pages);
        $failedRun = $this->createRun(PageAuditRunStatus::FAILED);
        $this->loginAdmin();

        $crawler = $this->client->request('GET', '/page-audit/');

        $runIds = $crawler->filter('tr[data-page-audit-run]')->each(static fn (Crawler $node): string => (string) $node->attr('data-page-audit-run'));
        $this->assertSame([$failedRun->id, $finishedRun->id], $runIds);
        $finishedSelector = 'tr[data-page-audit-run="' . $finishedRun->id . '"]';
        $finishedRow = $crawler->filter($finishedSelector);
        $requestCount = $finishedRow->filter('td.pa-num')->first()->text();
        $this->assertSame('4', $requestCount);
        $deleteForms = $finishedRow->filter('form[data-page-audit-delete-form]');
        $this->assertCount(1, $deleteForms);
    }

    public function testStorageDeletesAllReports(): void
    {
        $this->createRun(PageAuditRunStatus::FINISHED);
        $this->createRun(PageAuditRunStatus::FAILED);
        $this->loginAdmin();
        $crawler = $this->client->request('GET', '/page-audit/');
        $this->assertSelectorTextContains('[data-page-audit-storage]', '2 reports');
        $deleteForm = $crawler->filter('[data-page-audit-storage] form')->first()->form();

        $this->client->submit($deleteForm);

        $this->assertResponseRedirects('/page-audit/');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[data-page-audit-storage]', 'No reports');
        $this->assertSelectorNotExists('[data-page-audit-storage] form');
    }

    public function testActiveRunHasNoDeleteAll(): void
    {
        $this->createRun(PageAuditRunStatus::RUNNING);
        $this->loginAdmin();

        $crawler = $this->client->request('GET', '/page-audit/');

        $deleteAllCount = $crawler->filter('[data-page-audit-storage] form[action="/page-audit/clear"]')->count();
        $resetCount = $crawler->filter('[data-page-audit-storage] form[action="/page-audit/reset"]')->count();
        $this->assertSame(0, $deleteAllCount);
        $this->assertSame(1, $resetCount);
    }

    public function testResetRemovesActiveRuns(): void
    {
        $this->createRun(PageAuditRunStatus::FINISHED);
        $activeRun = $this->createRun(PageAuditRunStatus::RUNNING);
        $this->loginAdmin();
        $crawler = $this->client->request('GET', '/page-audit/');
        $resetForm = $crawler->filter('[data-page-audit-storage] form[action="/page-audit/reset"]')->form();

        $this->client->submit($resetForm);

        $this->assertResponseRedirects('/page-audit/');
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
        $storedRun = $this->runStorage()->get($activeRun->id);
        $this->assertNull($storedRun);
        $isCancelRequested = $this->runStorage()->isCancelRequested($activeRun->id);
        $this->assertTrue($isCancelRequested);
        $registry = $this->runStorage()->getRegistry();
        $registryIds = array_column($registry, 'runId');
        $this->assertSame([$activeRun->id], $registryIds);
    }

    public function testShowsActiveRunPanel(): void
    {
        $run = $this->createRun(PageAuditRunStatus::RUNNING);
        $this->loginAdmin();

        $crawler = $this->client->request('GET', '/page-audit/');

        $statusUrl = $crawler->filter('[data-page-audit-status]')->attr('data-page-audit-status');
        $expectedUrl = '/page-audit/' . $run->id . '/status';
        $this->assertSame($expectedUrl, $statusUrl);
        $this->assertSelectorExists('button[data-page-audit-submit][disabled]');
    }
}
