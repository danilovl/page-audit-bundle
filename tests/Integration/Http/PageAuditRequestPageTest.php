<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationModes;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;

class PageAuditRequestPageTest extends PageAuditWebTestCase
{
    public function testRendersRequestWithMetrics(): void
    {
        $pages = $this->samplePages();
        $run = $this->createRun(pages: $pages);
        $collector = new PageAuditCollector;
        $collector->start('0123456789abcdef01234567', microtime(true), null, null, new PageAuditIsolationModes);
        $collector->addQuery('SELECT id FROM product WHERE id = 5', 1.2);
        $collector->addQuery('SELECT id FROM product WHERE id = 6', 0.8);
        $collector->addExternalCall('GET', 'https://api.example.com/rates');
        $collector->addSimulatedEffect('Mail', 'Welcome → user@example.com');
        $metrics = $collector->finish('api_product_list', 'App\Controller\ApiController::list');
        $this->runStorage()->savePageMetrics($run->id, 1, $metrics, 3_600);
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/pages/1';

        $crawler = $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Request #2');
        $this->assertSelectorTextContains('body', '/api/products');
        $this->assertSelectorTextContains('body', 'https://api.example.com/rates');
        $this->assertSelectorTextContains('body', 'Welcome → user@example.com');
        $sqlCells = $crawler->filter('td.pa-sql');
        $this->assertCount(1, $sqlCells);
        $keyword = $sqlCells->filter('.pa-sql-keyword')->first()->text();
        $this->assertSame('SELECT', $keyword);
    }

    public function testRendersRequestWithoutMetrics(): void
    {
        $pages = $this->samplePages();
        $run = $this->createRun(pages: $pages);
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/pages/3';

        $crawler = $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', '/broken');
        $sqlCells = $crawler->filter('td.pa-sql');
        $this->assertCount(0, $sqlCells);
    }

    public function testMissingRequestIsNotFound(): void
    {
        $pages = $this->samplePages();
        $run = $this->createRun(pages: $pages);
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/pages/4';

        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testUnknownRunIsNotFound(): void
    {
        $this->loginAdmin();

        $this->client->request('GET', '/page-audit/0123456789abcdef01234567/pages/0');

        $this->assertResponseStatusCodeSame(404);
    }
}
