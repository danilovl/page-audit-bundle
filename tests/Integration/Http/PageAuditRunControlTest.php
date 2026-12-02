<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunDriver,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;

class PageAuditRunControlTest extends PageAuditWebTestCase
{
    public function testCancelRequestsCancel(): void
    {
        $run = $this->createRun(PageAuditRunStatus::RUNNING);
        $this->loginAdmin();
        $token = $this->csrfToken();
        $url = '/page-audit/' . $run->id . '/cancel';

        $this->client->request('POST', $url, ['_token' => $token]);

        $expectedUrl = '/page-audit/' . $run->id;
        $this->assertResponseRedirects($expectedUrl);
        $isCancelRequested = $this->runStorage()->isCancelRequested($run->id);
        $this->assertTrue($isCancelRequested);
    }

    public function testCancelUnknownRunIsNotFound(): void
    {
        $this->loginAdmin();
        $token = $this->csrfToken();

        $this->client->request('POST', '/page-audit/0123456789abcdef01234567/cancel', ['_token' => $token]);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testCancelWithoutTokenIsDenied(): void
    {
        $run = $this->createRun(PageAuditRunStatus::RUNNING);
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/cancel';

        $this->client->request('POST', $url);

        $this->assertResponseStatusCodeSame(403);
        $isCancelRequested = $this->runStorage()->isCancelRequested($run->id);
        $this->assertFalse($isCancelRequested);
    }

    public function testResumeRestartsFailedRun(): void
    {
        $run = $this->createRun(PageAuditRunStatus::FAILED);
        $run->error = 'Worker stopped.';
        $this->saveRun($run);
        $this->runStorage()->requestCancel($run->id, 60);
        $this->loginAdmin();
        $token = $this->csrfToken();
        $url = '/page-audit/' . $run->id . '/resume';

        $this->client->request('POST', $url, ['_token' => $token]);

        $expectedUrl = '/page-audit/' . $run->id;
        $this->assertResponseRedirects($expectedUrl);
        $resumedRun = $this->runStorage()->get($run->id);
        $this->assertNotNull($resumedRun);
        $this->assertSame(PageAuditRunStatus::RUNNING, $resumedRun->status);
        $this->assertSame(PageAuditRunDriver::PAGE, $resumedRun->driver);
        $this->assertNull($resumedRun->error);
        $this->assertNull($resumedRun->finishedAt);
        $isCancelRequested = $this->runStorage()->isCancelRequested($run->id);
        $this->assertFalse($isCancelRequested);
    }

    public function testResumeIgnoresFinishedRun(): void
    {
        $run = $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();
        $url = '/page-audit/' . $run->id . '/resume';

        $this->client->request('POST', $url, ['_token' => $token]);

        $expectedUrl = '/page-audit/' . $run->id;
        $this->assertResponseRedirects($expectedUrl);
        $storedRun = $this->runStorage()->get($run->id);
        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunStatus::FINISHED, $storedRun->status);
    }

    public function testTickReturnsStatus(): void
    {
        $pages = $this->samplePages();
        $run = $this->createRun(pages: $pages);
        $this->loginAdmin();
        $token = $this->csrfToken();
        $url = '/page-audit/' . $run->id . '/tick';

        $this->client->request('POST', $url, [], [], ['HTTP_X_CSRF_TOKEN' => $token]);

        $this->assertResponseIsSuccessful();
        $data = $this->jsonResponse();
        $this->assertSame($run->id, $data['id']);
        $this->assertSame('finished', $data['status']);
        $this->assertSame(4, $data['pageCount']);
    }

    public function testTickWithoutTokenIsDenied(): void
    {
        $run = $this->createRun();
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/tick';

        $this->client->request('POST', $url);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testTickUnknownRunIsNotFound(): void
    {
        $this->loginAdmin();
        $token = $this->csrfToken();

        $this->client->request('POST', '/page-audit/0123456789abcdef01234567/tick', ['_token' => $token]);

        $this->assertResponseStatusCodeSame(404);
    }
}
