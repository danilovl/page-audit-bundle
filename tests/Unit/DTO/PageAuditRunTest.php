<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIsolationModes,
    PageAuditPage,
    PageAuditQueueItem,
    PageAuditRun,
    PageAuditSkippedRoute,
    PageAuditValues
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditPageType,
    PageAuditRunDriver,
    PageAuditRunStatus,
    PageAuditSkipReason,
    PageAuditUrlSource
};
use DateTimeImmutable;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunTest extends TestCase
{
    public function testLaneCookiesDefaultToEmpty(): void
    {
        $run = $this->createRun();

        $cookies = $run->getLaneCookies(2);

        $this->assertTrue($cookies->isEmpty());
    }

    public function testSetLaneCookiesFillsGaps(): void
    {
        $run = $this->createRun();
        $cookies = new PageAuditValues(['PHPSESSID' => 'abc']);
        $run->setLaneCookies(2, $cookies);

        $firstLane = $run->getLaneCookies(0);
        $secondLane = $run->getLaneCookies(1);

        $this->assertCount(3, $run->lanes);
        $this->assertTrue($firstLane->isEmpty());
        $this->assertTrue($secondLane->isEmpty());
        $this->assertSame($cookies, $run->getLaneCookies(2));
    }

    public function testSetLaneCookiesReplacesLane(): void
    {
        $run = $this->createRun();
        $oldCookies = new PageAuditValues(['PHPSESSID' => 'old']);
        $newCookies = new PageAuditValues(['PHPSESSID' => 'new']);
        $run->setLaneCookies(0, $oldCookies);
        $run->setLaneCookies(1, $oldCookies);
        $run->setLaneCookies(0, $newCookies);

        $this->assertCount(2, $run->lanes);
        $this->assertSame($newCookies, $run->getLaneCookies(0));
        $this->assertSame($oldCookies, $run->getLaneCookies(1));
    }

    public function testCountsPagesAndQueues(): void
    {
        $run = $this->createRun();
        $item = $this->createQueueItem();
        $run->pages = [$this->createPage(), $this->createPage()];
        $run->queue = [$item, $item, $item];
        $run->deleteQueue = [$item];

        $this->assertSame(2, $run->getPageCount());
        $this->assertSame(4, $run->getQueueCount());
    }

    public function testUpdateProcessedCountNeverDecreases(): void
    {
        $run = $this->createRun();
        $run->pages = [$this->createPage()];
        $run->skippedRoutes = [$this->createSkippedRoute()];
        $run->updateProcessedCount();

        $this->assertSame(2, $run->processedCount);

        $run->processedCount = 10;
        $run->updateProcessedCount();

        $this->assertSame(10, $run->processedCount);
    }

    #[DataProvider('provideDoneAndTotalCountCases')]
    public function testDoneAndTotalCount(
        PageAuditRunStatus $status,
        int $plannedTotal,
        int $processedCount,
        int $expectedDone,
        int $expectedTotal
    ): void {
        $run = $this->createRun(status: $status);
        $run->plannedTotal = $plannedTotal;
        $run->processedCount = $processedCount;
        $run->pages = [$this->createPage(), $this->createPage()];
        $run->skippedRoutes = [$this->createSkippedRoute()];

        $this->assertSame($expectedDone, $run->getDoneCount());
        $this->assertSame($expectedTotal, $run->getTotalCount());
    }

    #[DataProvider('provideProgressCases')]
    public function testProgress(
        PageAuditRunStatus $status,
        int $plannedTotal,
        int $processedCount,
        float $expected
    ): void {
        $run = $this->createRun(status: $status);
        $run->plannedTotal = $plannedTotal;
        $run->processedCount = $processedCount;

        $this->assertSame($expected, $run->getProgress());
    }

    public function testIsolationChangesListNonAuto(): void
    {
        $isolationData = [
            'messenger' => 'drop',
            'http' => 'block',
            'mailer' => 'real'
        ];
        $isolation = new PageAuditIsolationModes($isolationData);
        $run = $this->createRun();
        $run->isolation = $isolation;

        $this->assertSame(['messenger: drop', 'mailer: real'], $run->getIsolationChanges());
    }

    public function testIsolationChangesEmpty(): void
    {
        $run = $this->createRun();

        $this->assertSame([], $run->getIsolationChanges());
    }

    public function testIsPageDriven(): void
    {
        $pageRun = $this->createRun();
        $workerRun = $this->createRun();
        $workerRun->driver = PageAuditRunDriver::WORKER;

        $this->assertTrue($pageRun->isPageDriven());
        $this->assertFalse($workerRun->isPageDriven());
    }

    public function testRequestLimit(): void
    {
        $run = $this->createRun();

        $this->assertSame(2_000, $run->getRequestLimit());

        $run->plannedTotal = 300;

        $this->assertSame(4_000, $run->getRequestLimit());
    }

    public function testIsWaiting(): void
    {
        $queuedRun = $this->createRun(status: PageAuditRunStatus::QUEUED);
        $waitingRun = $this->createRun(status: PageAuditRunStatus::QUEUED);
        $waitingRun->previousRunId = 'previous';
        $runningRun = $this->createRun();
        $runningRun->previousRunId = 'previous';

        $this->assertFalse($queuedRun->isWaiting());
        $this->assertTrue($waitingRun->isWaiting());
        $this->assertFalse($runningRun->isWaiting());
    }

    #[DataProvider('provideIsStalledCases')]
    public function testIsStalled(
        PageAuditRunStatus $status,
        ?string $previousRunId,
        ?string $updatedAt,
        bool $expected
    ): void {
        $run = $this->createRun(status: $status, createdAt: '-1000 seconds');
        $run->previousRunId = $previousRunId;
        $run->updatedAt = $updatedAt === null ? null : new DateTimeImmutable($updatedAt);

        $this->assertSame($expected, $run->isStalled(60));
    }

    #[DataProvider('provideCanResumeCases')]
    public function testCanResume(
        PageAuditRunStatus $status,
        string $updatedAt,
        bool $expected
    ): void {
        $run = $this->createRun(status: $status);
        $run->updatedAt = new DateTimeImmutable($updatedAt);

        $this->assertSame($expected, $run->canResume(60));
    }

    public function testDurationWithoutStart(): void
    {
        $run = $this->createRun();

        $this->assertNull($run->getDurationSeconds());
    }

    public function testDurationOfFinishedRun(): void
    {
        $run = $this->createRun(status: PageAuditRunStatus::FINISHED);
        $run->startedAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $run->finishedAt = new DateTimeImmutable('2026-01-01 10:02:05');

        $this->assertSame(125, $run->getDurationSeconds());
    }

    public function testDurationOfActiveRun(): void
    {
        $run = $this->createRun();
        $run->startedAt = new DateTimeImmutable('-30 seconds');

        $duration = $run->getDurationSeconds();

        $this->assertNotNull($duration);
        $this->assertGreaterThanOrEqual(30, $duration);
        $this->assertLessThanOrEqual(32, $duration);
    }

    public static function provideDoneAndTotalCountCases(): Generator
    {
        yield 'handled above processed' => [PageAuditRunStatus::RUNNING, 10, 1, 3, 10];
        yield 'processed above handled' => [PageAuditRunStatus::RUNNING, 10, 7, 7, 10];
        yield 'done above planned' => [PageAuditRunStatus::RUNNING, 2, 0, 3, 3];
        yield 'finished counts planned' => [PageAuditRunStatus::FINISHED, 10, 5, 10, 10];
        yield 'cancelled keeps done' => [PageAuditRunStatus::CANCELLED, 10, 5, 5, 10];
    }

    public static function provideProgressCases(): Generator
    {
        yield 'finished' => [PageAuditRunStatus::FINISHED, 10, 2, 100.0];
        yield 'failed' => [PageAuditRunStatus::FAILED, 10, 2, 100.0];
        yield 'cancelled' => [PageAuditRunStatus::CANCELLED, 0, 0, 100.0];
        yield 'nothing planned' => [PageAuditRunStatus::RUNNING, 0, 0, 0.0];
        yield 'one third' => [PageAuditRunStatus::RUNNING, 3, 1, 33.3];
        yield 'capped below hundred' => [PageAuditRunStatus::RUNNING, 10, 10, 99.0];
        yield 'queued' => [PageAuditRunStatus::QUEUED, 8, 2, 25.0];
    }

    public static function provideIsStalledCases(): Generator
    {
        yield 'idle running' => [PageAuditRunStatus::RUNNING, null, '-120 seconds', true];
        yield 'fresh running' => [PageAuditRunStatus::RUNNING, null, '-10 seconds', false];
        yield 'idle by created at' => [PageAuditRunStatus::RUNNING, null, null, true];
        yield 'idle queued' => [PageAuditRunStatus::QUEUED, null, '-120 seconds', true];
        yield 'waiting queued' => [PageAuditRunStatus::QUEUED, 'previous', '-120 seconds', false];
        yield 'finished' => [PageAuditRunStatus::FINISHED, null, '-120 seconds', false];
        yield 'failed' => [PageAuditRunStatus::FAILED, null, '-120 seconds', false];
    }

    public static function provideCanResumeCases(): Generator
    {
        yield 'failed' => [PageAuditRunStatus::FAILED, '-1 second', true];
        yield 'stalled' => [PageAuditRunStatus::RUNNING, '-120 seconds', true];
        yield 'running' => [PageAuditRunStatus::RUNNING, '-1 second', false];
        yield 'finished' => [PageAuditRunStatus::FINISHED, '-120 seconds', false];
        yield 'cancelled' => [PageAuditRunStatus::CANCELLED, '-120 seconds', false];
    }

    private function createRun(
        PageAuditRunStatus $status = PageAuditRunStatus::RUNNING,
        string $createdAt = 'now'
    ): PageAuditRun {
        $createdAtDate = new DateTimeImmutable($createdAt);

        return new PageAuditRun(
            id: 'run',
            status: $status,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 100,
            createdAt: $createdAtDate
        );
    }

    private function createQueueItem(): PageAuditQueueItem
    {
        return new PageAuditQueueItem(
            url: '/products',
            route: 'product_list',
            type: PageAuditPageType::PAGE,
            source: PageAuditUrlSource::ROUTE
        );
    }

    private function createSkippedRoute(): PageAuditSkippedRoute
    {
        return new PageAuditSkippedRoute(
            route: 'product_edit',
            path: '/products/{id}/edit',
            reason: PageAuditSkipReason::NO_RECORDS
        );
    }

    private function createPage(): PageAuditPage
    {
        return new PageAuditPage(
            index: 0,
            url: '/products',
            route: 'product_list',
            type: PageAuditPageType::PAGE,
            source: PageAuditUrlSource::ROUTE,
            method: 'GET',
            statusCode: 200,
            contentType: 'text/html',
            redirectUrl: null,
            totalMs: 100.0,
            ttfbMs: 90.0,
            sizeBytes: 1_000,
            gzipSizeBytes: 300,
            elementCount: 100,
            scriptCount: 1,
            styleCount: 1,
            imageCount: 0,
            hasMetrics: true,
            serverMs: 80.0,
            bootMs: 5.0,
            controllerMs: 50.0,
            queryCount: 5,
            queryTimeMs: 1.0,
            repeatedQueryCount: 0,
            maxQueryRepeat: 1,
            slowestQueryMs: 1.0,
            memoryPeakBytes: 1_000_000,
            error: null,
            grade: PageAuditGrade::GOOD,
            issues: []
        );
    }
}
