<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditException,
    PageAuditFinding,
    PageAuditIssue,
    PageAuditPage,
    PageAuditQuery,
    PageAuditRun,
    PageAuditServerMetrics,
    PageAuditSkippedRoute
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditFindingKind,
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditRunStatus,
    PageAuditSkipReason
};
use Danilovl\PageAuditBundle\Factory\PageAuditFindingFactory;
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditPageTrait,
    PageAuditSettingsTrait
};
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class PageAuditFindingFactoryTest extends TestCase
{
    use PageAuditPageTrait;
    use PageAuditSettingsTrait;

    private PageAuditFindingFactory $factory;

    protected function setUp(): void
    {
        $settings = $this->createSettings();
        $this->factory = new PageAuditFindingFactory($settings);
    }

    public function testSameExceptionIsOneFinding(): void
    {
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '500');
        $firstPage = $this->createPage(index: 0, url: '/a', statusCode: 500, issues: [$statusIssue]);
        $secondPage = $this->createPage(index: 1, url: '/b', statusCode: 500, issues: [$statusIssue]);
        $exception = new PageAuditException(
            class: 'App\\Exception\\BrokenException',
            message: 'Broken',
            file: 'src/Service/Broken.php',
            line: 12
        );
        $metrics = $this->createMetrics(exception: $exception);
        $run = $this->createRun([$firstPage, $secondPage]);
        $metricsByIndex = [
            0 => $metrics,
            1 => $metrics
        ];

        $findings = $this->factory->createForRun($run, $metricsByIndex);

        $this->assertCount(1, $findings);
        $finding = $findings[0];
        $this->assertSame(PageAuditFindingKind::EXCEPTION, $finding->kind);
        $this->assertSame('BrokenException', $finding->title);
        $this->assertSame('src/Service/Broken.php:12', $finding->location);
        $this->assertSame(2, $finding->pageCount);
        $this->assertCount(2, $finding->examples);
    }

    public function testHandledExceptionIsNotFinding(): void
    {
        $validationIssue = new PageAuditIssue(PageAuditIssueType::VALIDATION_FAILED, PageAuditGrade::WARNING, '400');
        $page = $this->createPage(method: 'POST', route: 'api_create', statusCode: 400, issues: [$validationIssue]);
        $exception = new PageAuditException('UnexpectedValueException', 'Bad input', 'vendor/a.php', 1);
        $metrics = $this->createMetrics(exception: $exception);

        $findings = $this->factory->createForPage($page, $metrics);

        $kinds = $this->kinds($findings);
        $this->assertSame([PageAuditFindingKind::NOT_TESTED], $kinds);
        $this->assertSame('POST api_create', $findings[0]->title);
    }

    public function testRepeatedQueryGroupsPages(): void
    {
        $query = new PageAuditQuery('SELECT * FROM category WHERE id = ?', 40, 20.0, 1.0);
        $firstPage = $this->createPage(index: 0);
        $secondPage = $this->createPage(index: 1);
        $firstMetrics = $this->createMetrics(queries: [$query]);
        $smallQuery = new PageAuditQuery('SELECT * FROM category WHERE id = ?', 12, 5.0, 1.0);
        $secondMetrics = $this->createMetrics(queries: [$smallQuery]);
        $run = $this->createRun([$firstPage, $secondPage]);
        $metricsByIndex = [
            0 => $firstMetrics,
            1 => $secondMetrics
        ];

        $findings = $this->factory->createForRun($run, $metricsByIndex);

        $this->assertCount(1, $findings);
        $finding = $findings[0];
        $this->assertSame(PageAuditFindingKind::REPEATED_QUERY, $finding->kind);
        $this->assertSame('category', $finding->title);
        $this->assertSame(PageAuditGrade::CRITICAL, $finding->grade);
        $this->assertSame(40.0, $finding->maxValue);
        $this->assertSame(2, $finding->pageCount);
    }

    public function testGetWriteIsFinding(): void
    {
        $page = $this->createPage();
        $query = new PageAuditQuery('UPDATE product SET viewed = ?', 1, 1.0, 1.0);
        $metrics = $this->createMetrics(queries: [$query]);

        $findings = $this->factory->createForPage($page, $metrics);

        $this->assertSame([PageAuditFindingKind::WRITE_ON_READ], $this->kinds($findings));
        $this->assertSame('UPDATE product', $findings[0]->title);
    }

    public function testExternalCallsGroupByHost(): void
    {
        $page = $this->createPage();
        $metrics = $this->createMetrics(externalCalls: ['GET https://api.test/a', 'POST https://api.test/b']);

        $findings = $this->factory->createForPage($page, $metrics);

        $this->assertCount(1, $findings);
        $this->assertSame('api.test', $findings[0]->title);
        $this->assertSame(1, $findings[0]->pageCount);
        $this->assertSame(2.0, $findings[0]->totalValue);
    }

    public function testCriticalFindingsGoFirst(): void
    {
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '502');
        $page = $this->createPage(statusCode: 502, issues: [$statusIssue]);
        $metrics = $this->createMetrics(externalCalls: ['GET https://api.test/a']);

        $findings = $this->factory->createForPage($page, $metrics);

        $this->assertSame([PageAuditFindingKind::HTTP_ERROR, PageAuditFindingKind::EXTERNAL_HTTP], $this->kinds($findings));
        $this->assertSame('HTTP 502', $findings[0]->title);
    }

    public function testCoverageIgnoresRoleRoutes(): void
    {
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '500');
        $validationIssue = new PageAuditIssue(PageAuditIssueType::VALIDATION_FAILED, PageAuditGrade::WARNING, '422');
        $pages = [
            $this->createPage(index: 0, route: 'home'),
            $this->createPage(index: 1, route: 'list', statusCode: 500, issues: [$statusIssue]),
            $this->createPage(index: 2, route: 'create', method: 'POST', statusCode: 422, issues: [$validationIssue]),
            $this->createPage(index: 3, route: 'edit', method: 'POST', statusCode: 302)
        ];
        $run = $this->createRun($pages);
        $run->skippedRoutes = [
            new PageAuditSkippedRoute('admin', '/admin', PageAuditSkipReason::ROLE),
            new PageAuditSkippedRoute('show', '/show/{id}', PageAuditSkipReason::NO_RECORDS),
            new PageAuditSkippedRoute('home', '/', PageAuditSkipReason::LIMIT)
        ];

        $coverage = $this->factory->createCoverage($run);

        $this->assertSame(5, $coverage->routeCount);
        $this->assertSame(2, $coverage->testedRouteCount);
        $this->assertSame(1, $coverage->rejectedRouteCount);
        $this->assertSame(1, $coverage->failedRouteCount);
        $this->assertSame(1, $coverage->skippedRouteCount);
        $this->assertSame(1, $coverage->roleRouteCount);
        $this->assertSame(40.0, $coverage->testedPercent);
        $this->assertSame(20.0, $coverage->rejectedPercent);
        $this->assertSame(20.0, $coverage->failedPercent);
        $this->assertSame(2, $coverage->readCount);
        $this->assertSame(1, $coverage->readErrorCount);
        $this->assertSame(2, $coverage->writeCount);
        $this->assertSame(1, $coverage->writeAcceptedCount);
        $this->assertSame(1, $coverage->writeRejectedCount);
        $this->assertSame(0, $coverage->writeErrorCount);
        $this->assertCount(1, $coverage->skipReasons);
        $this->assertSame(PageAuditSkipReason::NO_RECORDS, $coverage->skipReasons[0]->reason);
    }

    public function testRouteWithFailedPageFails(): void
    {
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '500');
        $validationIssue = new PageAuditIssue(PageAuditIssueType::VALIDATION_FAILED, PageAuditGrade::WARNING, '422');
        $pages = [
            $this->createPage(index: 0, route: 'list'),
            $this->createPage(index: 1, route: 'list', statusCode: 500, issues: [$statusIssue]),
            $this->createPage(index: 2, route: 'create'),
            $this->createPage(index: 3, route: 'create', method: 'POST', statusCode: 422, issues: [$validationIssue])
        ];
        $run = $this->createRun($pages);

        $coverage = $this->factory->createCoverage($run);

        $this->assertSame(0, $coverage->testedRouteCount);
        $this->assertSame(1, $coverage->rejectedRouteCount);
        $this->assertSame(1, $coverage->failedRouteCount);
    }

    public function testHttpErrorsIgnoreIds(): void
    {
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '404');
        $pages = [
            $this->createPage(index: 0, statusCode: 404, issues: [$statusIssue], error: 'Product 15 not found'),
            $this->createPage(index: 1, statusCode: 404, issues: [$statusIssue], error: 'Product 27 not found')
        ];
        $run = $this->createRun($pages);

        $findings = $this->factory->createForRun($run, []);

        $this->assertCount(1, $findings);
        $this->assertSame(2, $findings[0]->pageCount);
        $this->assertTrue($findings[0]->hasIssue);
    }

    public function testHttpErrorsKeepQuotedText(): void
    {
        $statusIssue = new PageAuditIssue(PageAuditIssueType::STATUS, PageAuditGrade::CRITICAL, '404');
        $pages = [
            $this->createPage(index: 0, statusCode: 404, issues: [$statusIssue], error: 'No route found for "GET /a"'),
            $this->createPage(index: 1, statusCode: 404, issues: [$statusIssue], error: 'No route found for "GET /b"')
        ];
        $run = $this->createRun($pages);

        $findings = $this->factory->createForRun($run, []);

        $this->assertCount(2, $findings);
    }

    public function testFindingWithoutPageIssue(): void
    {
        $page = $this->createPage();
        $query = new PageAuditQuery('UPDATE product SET viewed = ?', 1, 1.0, 1.0);
        $metrics = $this->createMetrics(queries: [$query]);

        $findings = $this->factory->createForPage($page, $metrics);

        $this->assertFalse($findings[0]->hasIssue);
    }

    /**
     * @param list<PageAuditFinding> $findings
     * @return list<PageAuditFindingKind>
     */
    private function kinds(array $findings): array
    {
        return array_map(static fn (PageAuditFinding $finding): PageAuditFindingKind => $finding->kind, $findings);
    }

    /**
     * @param list<PageAuditPage> $pages
     */
    private function createRun(array $pages): PageAuditRun
    {
        return new PageAuditRun(
            id: 'run',
            status: PageAuditRunStatus::FINISHED,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 10,
            createdAt: new DateTimeImmutable,
            pages: $pages
        );
    }

    /**
     * @param list<PageAuditQuery> $queries
     * @param list<string> $externalCalls
     */
    private function createMetrics(
        array $queries = [],
        array $externalCalls = [],
        ?PageAuditException $exception = null
    ): PageAuditServerMetrics {
        return new PageAuditServerMetrics(
            route: 'home',
            controller: null,
            totalMs: 10.0,
            bootMs: 1.0,
            beforeControllerMs: 1.0,
            controllerMs: 8.0,
            memoryPeakBytes: 0,
            queryCount: count($queries),
            queryTimeMs: 0.0,
            queries: $queries,
            externalCalls: $externalCalls,
            exception: $exception
        );
    }
}
