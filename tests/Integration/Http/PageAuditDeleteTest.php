<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\Enum\PageAuditRunStatus;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;

class PageAuditDeleteTest extends PageAuditWebTestCase
{
    private const array JSON_HEADERS = ['HTTP_ACCEPT' => 'application/json'];

    public function testDeletesRunAsJson(): void
    {
        $run = $this->createRun();
        $keptRun = $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();
        $url = '/page-audit/' . $run->id . '/delete';

        $this->client->request('POST', $url, ['_token' => $token], [], self::JSON_HEADERS);

        $this->assertResponseIsSuccessful();
        $data = $this->jsonResponse();
        $expectedData = [
            'deleted' => [$run->id]
        ];
        $deletedData = ['deleted' => $data['deleted'] ?? null];
        $this->assertSame($expectedData, $deletedData);
        $storedRun = $this->runStorage()->get($run->id);
        $this->assertNull($storedRun);
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([$keptRun->id], $listedIds);
    }

    public function testDeletesRunWithRedirect(): void
    {
        $run = $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();
        $url = '/page-audit/' . $run->id . '/delete';

        $this->client->request('POST', $url, ['_token' => $token]);

        $this->assertResponseRedirects('/page-audit/');
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
    }

    public function testDeletesSelectedRunsAsJson(): void
    {
        $firstRun = $this->createRun();
        $secondRun = $this->createRun();
        $keptRun = $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();
        $parameters = [
            '_token' => $token,
            'ids' => [$firstRun->id, $secondRun->id, '0123456789abcdef01234567']
        ];

        $this->client->request('POST', '/page-audit/delete-selected', $parameters, [], self::JSON_HEADERS);

        $this->assertResponseIsSuccessful();
        $data = $this->jsonResponse();
        $expectedData = [
            'deleted' => [$firstRun->id, $secondRun->id]
        ];
        $deletedData = ['deleted' => $data['deleted'] ?? null];
        $this->assertSame($expectedData, $deletedData);
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([$keptRun->id], $listedIds);
    }

    public function testDeletesSelectedRunsWithRedirect(): void
    {
        $run = $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();
        $parameters = [
            '_token' => $token,
            'ids' => [$run->id]
        ];

        $this->client->request('POST', '/page-audit/delete-selected', $parameters);

        $this->assertResponseRedirects('/page-audit/');
        $storedRun = $this->runStorage()->get($run->id);
        $this->assertNull($storedRun);
    }

    public function testDeleteSelectedWithoutIds(): void
    {
        $run = $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();

        $this->client->request('POST', '/page-audit/delete-selected', ['_token' => $token], [], self::JSON_HEADERS);

        $data = $this->jsonResponse();
        $expectedData = [
            'deleted' => []
        ];
        $deletedData = ['deleted' => $data['deleted'] ?? null];
        $this->assertSame($expectedData, $deletedData);
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([$run->id], $listedIds);
    }

    public function testClearsFinishedRunsAsJson(): void
    {
        $finishedRun = $this->createRun();
        $activeRun = $this->createRun(PageAuditRunStatus::RUNNING);
        $failedRun = $this->createRun(PageAuditRunStatus::FAILED);
        $this->loginAdmin();
        $token = $this->csrfToken();

        $this->client->request('POST', '/page-audit/clear', ['_token' => $token], [], self::JSON_HEADERS);

        $this->assertResponseIsSuccessful();
        $data = $this->jsonResponse();
        $expectedData = [
            'deleted' => [$failedRun->id, $finishedRun->id]
        ];
        $deletedData = ['deleted' => $data['deleted'] ?? null];
        $this->assertSame($expectedData, $deletedData);
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([$activeRun->id], $listedIds);
    }

    public function testClearsFinishedRunsWithRedirect(): void
    {
        $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();

        $this->client->request('POST', '/page-audit/clear', ['_token' => $token]);

        $this->assertResponseRedirects('/page-audit/');
        $listedIds = $this->runStorage()->listIds();
        $this->assertSame([], $listedIds);
    }

    public function testInvalidTokenIsDenied(): void
    {
        $run = $this->createRun();
        $this->loginAdmin();
        $url = '/page-audit/' . $run->id . '/delete';

        $this->client->request('POST', $url, ['_token' => 'invalid'], [], self::JSON_HEADERS);

        $this->assertResponseStatusCodeSame(403);
        $storedRun = $this->runStorage()->get($run->id);
        $this->assertNotNull($storedRun);
    }

    public function testTokenFromHeaderIsAccepted(): void
    {
        $this->createRun();
        $this->loginAdmin();
        $token = $this->csrfToken();
        $headers = [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token
        ];

        $this->client->request('POST', '/page-audit/clear', [], [], $headers);

        $this->assertResponseIsSuccessful();
    }
}
