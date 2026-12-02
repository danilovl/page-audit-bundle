<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;

class PageAuditStatusTest extends PageAuditWebTestCase
{
    public function testReturnsFinishedRunStatus(): void
    {
        $pages = $this->samplePages();
        $run = $this->createRun(pages: $pages);
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/status';

        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $data = $this->jsonResponse();
        $this->assertSame($run->id, $data['id']);
        $this->assertSame('finished', $data['status']);
        $this->assertFalse($data['isActive']);
        $this->assertSame('page', $data['driver']);
        $this->assertEquals(100, $data['progress']);
        $this->assertSame('4 / 4', $data['processedText']);
        $this->assertSame(4, $data['pageCount']);
        $this->assertSame(0, $data['queueCount']);
        $this->assertSame(60, $data['durationSeconds']);
        $this->assertSame('60 s', $data['durationText']);
        $this->assertFalse($data['canResume']);
    }

    public function testReturnsActiveRunStatus(): void
    {
        $run = $this->createRun(PageAuditRunStatus::RUNNING);
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/status';

        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $data = $this->jsonResponse();
        $this->assertSame('running', $data['status']);
        $this->assertTrue($data['isActive']);
        $this->assertEquals(0, $data['progress']);
        $this->assertFalse($data['canResume']);
    }

    public function testFailedRunCanResume(): void
    {
        $run = $this->createRun(PageAuditRunStatus::FAILED);
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/status';

        $this->client->request('GET', $url);

        $data = $this->jsonResponse();
        $this->assertSame('failed', $data['status']);
        $this->assertTrue($data['canResume']);
    }

    public function testUnknownRunIsNotFound(): void
    {
        $this->loginAdmin();

        $this->client->request('GET', '/page-audit/0123456789abcdef01234567/status');

        $this->assertResponseStatusCodeSame(404);
    }
}
