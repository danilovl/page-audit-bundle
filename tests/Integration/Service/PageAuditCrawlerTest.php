<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabaseChoice,
    PageAuditIsolationChoice,
    PageAuditStartRequest
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunDriver,
    PageAuditRunMode,
    PageAuditRunPhase,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditCrawler,
    PageAuditRunStorage
};
use Danilovl\PageAuditBundle\Tests\App\Entity\User;
use Danilovl\PageAuditBundle\Tests\Integration\Support\{
    PageAuditKernelTestCase,
    PageAuditStartRequestTrait
};
use DateTimeImmutable;
use LogicException;

class PageAuditCrawlerTest extends PageAuditKernelTestCase
{
    use PageAuditStartRequestTrait;

    private PageAuditCrawler $crawler;

    private PageAuditRunStorage $runStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crawler = $this->service(PageAuditCrawler::class);
        $this->runStorage = $this->service(PageAuditRunStorage::class);
    }

    public function testCreateSavesQueuedRun(): void
    {
        $request = $this->createStartRequest();

        $run = $this->crawler->create($request);
        $storedRun = $this->runStorage->get($run->id);
        $runIds = $this->runStorage->listIds();

        $this->assertNotNull($storedRun);
        $this->assertSame([$run->id], $runIds);
        $this->assertSame(PageAuditRunStatus::QUEUED, $storedRun->status);
        $this->assertSame(PageAuditRunPhase::PREPARE, $storedRun->phase);
        $this->assertSame(PageAuditRunMode::SIMULATION, $storedRun->mode);
        $this->assertSame(PageAuditRunDriver::PAGE, $storedRun->driver);
        $this->assertSame(self::ADMIN_EMAIL, $storedRun->username);
        $this->assertSame('http://localhost', $storedRun->baseUrl);
        $this->assertSame('test', $storedRun->environment);
        $this->assertSame(800, $storedRun->maxPages);
        $this->assertSame(1, $storedRun->concurrency);
        $this->assertSame(User::class, $storedRun->userClass);
        $this->assertNull($storedRun->role);
        $this->assertNull($storedRun->previousRunId);
        $this->assertNotNull($storedRun->updatedAt);
    }

    public function testCreateTargetsSandboxCopy(): void
    {
        $databasePath = $this->databasePath();
        $request = $this->createStartRequest(copyKey: $databasePath);

        $run = $this->crawler->create($request);

        $this->assertSame($this->copyReference(), $run->databaseReference);
        $this->assertSame($this->sandboxPath(), $run->sandboxDatabase);
        $this->assertSame($databasePath, $run->sourceDatabase);
        $this->assertTrue($run->isDatabaseCopied);
        $this->assertStringStartsWith('Pa-', $run->password);
        $this->assertFileDoesNotExist($this->sandboxPath());
    }

    public function testRoleRunHasNoUsername(): void
    {
        $request = $this->createStartRequest(['ROLE_ADMIN'], null, 0);

        $run = $this->crawler->create($request, 'ROLE_ADMIN', 'previous');

        $this->assertSame('', $run->username);
        $this->assertSame('ROLE_ADMIN', $run->role);
        $this->assertSame('previous', $run->previousRunId);
        $this->assertSame(1, $run->concurrency);
    }

    public function testRequestOverridesLimits(): void
    {
        $databaseChoice = new PageAuditDatabaseChoice;
        $isolationChoice = new PageAuditIsolationChoice;
        $request = new PageAuditStartRequest(
            username: self::ADMIN_EMAIL,
            baseUrl: 'http://localhost:8000///',
            databaseChoice: $databaseChoice,
            isolationChoice: $isolationChoice,
            maxPages: 25,
            concurrency: 4,
            driver: PageAuditRunDriver::WORKER,
            transport: 'async'
        );

        $run = $this->crawler->create($request);

        $this->assertSame('http://localhost:8000', $run->baseUrl);
        $this->assertSame(25, $run->maxPages);
        $this->assertSame(4, $run->concurrency);
        $this->assertSame(PageAuditRunDriver::WORKER, $run->driver);
        $this->assertSame('async', $run->transport);
    }

    public function testUnknownDatabaseIsRejected(): void
    {
        $request = $this->createStartRequest(copyKey: 'missing');

        $this->expectException(LogicException::class);

        $this->crawler->create($request);
    }

    public function testNotExistingDatabaseIsRejected(): void
    {
        $databasePath = $this->databasePath();
        $existingReference = 'db:' . $databasePath;
        $databaseChoice = new PageAuditDatabaseChoice(existingReference: $existingReference);
        $isolationChoice = new PageAuditIsolationChoice;
        $request = new PageAuditStartRequest(
            username: self::ADMIN_EMAIL,
            baseUrl: self::BASE_URL,
            databaseChoice: $databaseChoice,
            isolationChoice: $isolationChoice
        );

        $this->expectException(LogicException::class);

        $this->crawler->create($request);
    }

    public function testHistoryIsLimited(): void
    {
        $request = $this->createStartRequest();
        $firstRun = $this->crawler->create($request);
        for ($index = 0; $index < 10; $index++) {
            $this->crawler->create($request);
        }

        $lastRun = $this->crawler->create($request);
        $runIds = $this->runStorage->listIds();
        $firstStoredRun = $this->runStorage->get($firstRun->id);

        $this->assertCount(10, $runIds);
        $this->assertSame($lastRun->id, $runIds[0]);
        $this->assertNotContains($firstRun->id, $runIds);
        $this->assertNull($firstStoredRun);
    }

    public function testCancelRequestsStop(): void
    {
        $request = $this->createStartRequest();
        $run = $this->crawler->create($request);

        $this->crawler->cancel($run);
        $isCancelRequested = $this->runStorage->isCancelRequested($run->id);
        $storedRun = $this->runStorage->get($run->id);

        $this->assertTrue($isCancelRequested);
        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunStatus::QUEUED, $storedRun->status);
    }

    public function testResumeRestartsFailedRun(): void
    {
        $request = $this->createStartRequest();
        $run = $this->crawler->create($request);
        $this->crawler->cancel($run);
        $run->status = PageAuditRunStatus::FAILED;
        $run->error = 'Worker stopped.';
        $run->finishedAt = new DateTimeImmutable;

        $this->crawler->resume($run);
        $storedRun = $this->runStorage->get($run->id);
        $isCancelRequested = $this->runStorage->isCancelRequested($run->id);

        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunStatus::RUNNING, $storedRun->status);
        $this->assertNull($storedRun->error);
        $this->assertNull($storedRun->finishedAt);
        $this->assertFalse($isCancelRequested);
    }

    public function testResumeKeepsFinishedStatus(): void
    {
        $request = $this->createStartRequest();
        $run = $this->crawler->create($request);
        $run->status = PageAuditRunStatus::FINISHED;

        $this->crawler->resume($run);
        $storedRun = $this->runStorage->get($run->id);

        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunStatus::FINISHED, $storedRun->status);
    }

    public function testRunWaitsForActivePrevious(): void
    {
        $request = $this->createStartRequest();
        $firstRun = $this->crawler->create($request);
        $secondRun = $this->crawler->create($request, 'ROLE_ADMIN', $firstRun->id);

        $isWaiting = $this->crawler->isWaiting($secondRun);
        $firstRun->status = PageAuditRunStatus::FINISHED;
        $this->runStorage->save($firstRun, 60);
        $isWaitingAfterFinish = $this->crawler->isWaiting($secondRun);

        $this->assertTrue($isWaiting);
        $this->assertFalse($isWaitingAfterFinish);
        $isFirstWaiting = $this->crawler->isWaiting($firstRun);
        $this->assertFalse($isFirstWaiting);
    }
}
