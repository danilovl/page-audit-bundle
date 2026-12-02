<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunDriver,
    PageAuditRunMode,
    PageAuditRunPhase,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;

class PageAuditStartTest extends PageAuditWebTestCase
{
    public function testStartCreatesRun(): void
    {
        $this->loginAdmin();
        $crawler = $this->client->request('GET', '/page-audit/');
        $sourceDatabase = (string) $crawler->filter('select[name="source_database"] option')->first()->attr('value');
        $token = (string) $crawler->filter('#page-audit-start-form input[name="_token"]')->attr('value');
        $parameters = [
            '_token' => $token,
            'database_mode' => 'copy',
            'source_database' => $sourceDatabase,
            'run_as' => '',
            'concurrency' => '2',
            'isolation_mode' => 'auto'
        ];

        $this->client->request('POST', '/page-audit/start', $parameters);

        $listedIds = $this->runStorage()->listIds();
        $this->assertCount(1, $listedIds);
        $run = $this->runStorage()->get($listedIds[0]);
        $this->assertNotNull($run);
        $expectedUrl = '/page-audit/' . $run->id;
        $this->assertResponseRedirects($expectedUrl);
        $this->assertSame(PageAuditRunStatus::QUEUED, $run->status);
        $this->assertSame(PageAuditRunMode::SIMULATION, $run->mode);
        $this->assertSame(PageAuditRunPhase::PREPARE, $run->phase);
        $this->assertSame(PageAuditRunDriver::PAGE, $run->driver);
        $this->assertSame(self::ADMIN_EMAIL, $run->username);
        $this->assertSame(2, $run->concurrency);
        $this->assertSame('http://localhost', $run->baseUrl);
        $this->assertTrue($run->isDatabaseCopied);
        $this->assertSame($sourceDatabase, $run->sourceDatabase);
        $this->assertStringEndsWith('test_page_audit.db', (string) $run->sandboxDatabase);
    }

    public function testStartedRunIsShownAsActive(): void
    {
        $this->loginAdmin();
        $crawler = $this->client->request('GET', '/page-audit/');
        $token = (string) $crawler->filter('#page-audit-start-form input[name="_token"]')->attr('value');
        $this->client->request('POST', '/page-audit/start', ['_token' => $token]);
        $listedIds = $this->runStorage()->listIds();

        $crawler = $this->client->request('GET', '/page-audit/');

        $statusUrl = $crawler->filter('[data-page-audit-status]')->attr('data-page-audit-status');
        $expectedUrl = '/page-audit/' . $listedIds[0] . '/status';
        $this->assertSame($expectedUrl, $statusUrl);
    }

    public function testUnknownDatabaseShowsError(): void
    {
        $this->loginAdmin();
        $token = $this->csrfToken();
        $parameters = [
            '_token' => $token,
            'database_mode' => 'existing',
            'existing_database' => 'db:unknown'
        ];

        $this->client->request('POST', '/page-audit/start', $parameters);

        $this->assertResponseRedirects('/page-audit/');
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.pa-alert--bad', 'The chosen database is not configured');
    }

    public function testStartUsesChosenBaseUrl(): void
    {
        $this->loginAdmin();
        $token = $this->csrfToken();
        $parameters = [
            '_token' => $token,
            'base_url' => 'http://nginx:8080/app/'
        ];

        $this->client->request('POST', '/page-audit/start', $parameters);

        $listedIds = $this->runStorage()->listIds();
        $run = $this->runStorage()->get($listedIds[0]);
        $this->assertNotNull($run);
        $this->assertSame('http://nginx:8080/app', $run->baseUrl);
    }

    public function testInvalidBaseUrlShowsError(): void
    {
        $this->loginAdmin();
        $token = $this->csrfToken();
        $parameters = [
            '_token' => $token,
            'base_url' => 'nginx'
        ];

        $this->client->request('POST', '/page-audit/start', $parameters);

        $this->assertResponseRedirects('/page-audit/');
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.pa-alert--bad', 'Base URL must be an http(s) address');
    }

    public function testStartWithoutTokenIsDenied(): void
    {
        $this->loginAdmin();

        $this->client->request('POST', '/page-audit/start', ['database_mode' => 'copy']);

        $this->assertResponseStatusCodeSame(403);
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
    }
}
