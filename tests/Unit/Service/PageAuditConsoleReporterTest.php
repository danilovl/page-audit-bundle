<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditRun,
    PageAuditSkippedRoute
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditPageType,
    PageAuditRunStatus,
    PageAuditSkipReason
};
use Danilovl\PageAuditBundle\Factory\{
    PageAuditChartFactory,
    PageAuditRunViewFactory,
    PageAuditSummaryFactory
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditConsoleReporter,
    PageAuditRouteNameResolver
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditPageTrait,
    PageAuditSettingsTrait
};
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

class PageAuditConsoleReporterTest extends TestCase
{
    use PageAuditPageTrait;
    use PageAuditSettingsTrait;

    private BufferedOutput $output;

    private SymfonyStyle $io;

    private PageAuditConsoleReporter $reporter;

    protected function setUp(): void
    {
        $settings = $this->createSettings();
        $summaryFactory = new PageAuditSummaryFactory;
        $routeNameResolver = new PageAuditRouteNameResolver($settings);
        $chartFactory = new PageAuditChartFactory($settings, $routeNameResolver);
        $runViewFactory = new PageAuditRunViewFactory($summaryFactory, $routeNameResolver, $chartFactory);
        $this->reporter = new PageAuditConsoleReporter($runViewFactory, $summaryFactory);

        $this->output = new BufferedOutput;
        $input = new ArrayInput([]);
        $this->io = new SymfonyStyle($input, $this->output);
    }

    public function testAnnounceCopiedDatabase(): void
    {
        $run = $this->createRun();
        $run->sourceDatabase = 'app';
        $run->sandboxDatabase = 'app_page_audit';
        $run->role = 'ROLE_ADMIN';
        $run->concurrency = 4;

        $this->reporter->announce($this->io, $run);

        $text = $this->outputText();
        $this->assertStringContainsString('Run run-1 as admin (ROLE_ADMIN)', $text);
        $this->assertStringContainsString('database app → app_page_audit', $text);
        $this->assertStringContainsString('4 parallel requests', $text);
    }

    public function testAnnounceExistingDatabase(): void
    {
        $run = $this->createRun();
        $run->isDatabaseCopied = false;
        $run->sandboxDatabase = 'app_test';

        $this->reporter->announce($this->io, $run);

        $text = $this->outputText();
        $this->assertStringContainsString('Run run-1 as admin:', $text);
        $this->assertStringContainsString('database app_test,', $text);
    }

    public function testProgressShowsCounts(): void
    {
        $run = $this->createRun();
        $page = $this->createPage();
        $run->pages = [$page];
        $run->plannedTotal = 5;

        $this->reporter->progress($this->io, $run);

        $text = $this->outputText();
        $this->assertStringContainsString('read: 1 of 5 requests.', $text);
    }

    public function testResultShowsSummary(): void
    {
        $run = $this->createRun();
        $run->status = PageAuditRunStatus::FINISHED;
        $run->error = 'Sandbox failed';
        $slowPage = $this->createPage(
            url: '/slow',
            totalMs: 2_000.0,
            queryCount: 12,
            grade: PageAuditGrade::CRITICAL
        );
        $apiPage = $this->createPage(
            index: 1,
            url: '/api/items',
            route: 'api_item_list',
            type: PageAuditPageType::API,
            totalMs: 50.0,
            queryCount: 3
        );
        $run->pages = [$slowPage, $apiPage];
        $skippedRoute = new PageAuditSkippedRoute('product_show', '/products/{id}', PageAuditSkipReason::NO_RECORDS);
        $run->skippedRoutes = [$skippedRoute];

        $this->reporter->result($this->io, $run);

        $text = $this->outputText();
        $this->assertStringContainsString('Sandbox failed', $text);
        $this->assertStringContainsString('/slow', $text);
        $this->assertStringContainsString('/api/items', $text);
        $this->assertStringContainsString('finished: 2 requests (1 API), 1 routes not opened', $text);
        $this->assertStringContainsString('good 1, warning 0, critical 1', $text);
        $this->assertStringContainsString('queries 15.', $text);
    }

    public function testRunsTableCountsStatuses(): void
    {
        $run = $this->createRun();
        $okPage = $this->createPage(statusCode: 200);
        $missingPage = $this->createPage(index: 1, statusCode: 404);
        $failedPage = $this->createPage(index: 2, statusCode: 0);
        $run->pages = [$okPage, $missingPage, $failedPage];
        $roleRoute = new PageAuditSkippedRoute('admin_panel', '/admin', PageAuditSkipReason::ROLE);
        $run->skippedRoutes = [$roleRoute];
        $run->id = 'abcdefghijkl';
        $run->username = '';

        $this->reporter->runs($this->io, [$run]);

        $text = $this->outputText();
        $this->assertStringContainsString('abcdefgh', $text);
        $this->assertStringNotContainsString('abcdefghi', $text);
        $this->assertMatchesRegularExpression('~running\s+read\s+4/4\s+3\s+3\s+0\s+0\s+1\s+0\s+1\s+0\s+1\s+1~', $text);
    }

    public function testProblemsListOnlyErrors(): void
    {
        $run = $this->createRun();
        $run->role = 'ROLE_USER';
        $okPage = $this->createPage(url: '/fine');
        $brokenPage = $this->createPage(
            index: 1,
            url: '/broken',
            route: 'broken',
            statusCode: 500,
            error: "Server\n   exploded"
        );
        $run->pages = [$okPage, $brokenPage];

        $this->reporter->problems($this->io, [$run], 40);

        $text = $this->outputText();
        $this->assertStringContainsString('run-1 ROLE_USER (admin): 1 problems', $text);
        $this->assertStringContainsString('/broken', $text);
        $this->assertStringContainsString('Server exploded', $text);
        $this->assertStringNotContainsString('/fine', $text);
    }

    public function testSkippedListsRoutes(): void
    {
        $run = $this->createRun();
        $longDetail = str_repeat('x', 50);
        $skippedRoute = new PageAuditSkippedRoute(
            route: 'product_show',
            path: '/products/{id}',
            reason: PageAuditSkipReason::NO_RECORDS,
            detail: $longDetail,
            method: 'GET'
        );
        $run->skippedRoutes = [$skippedRoute];

        $this->reporter->skipped($this->io, [$run], 10);

        $text = $this->outputText();
        $this->assertStringContainsString('run-1 (admin): 1 not opened', $text);
        $this->assertStringContainsString('no_records', $text);
        $this->assertStringContainsString('/products/{id}', $text);
        $this->assertStringContainsString('xxxxxxxxxx', $text);
        $this->assertStringNotContainsString('xxxxxxxxxxx', $text);
    }

    private function createRun(): PageAuditRun
    {
        $createdAt = new DateTimeImmutable('2026-01-02 10:30:00');

        return new PageAuditRun(
            id: 'run-1',
            status: PageAuditRunStatus::RUNNING,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 100,
            createdAt: $createdAt
        );
    }

    private function outputText(): string
    {
        $text = $this->output->fetch();

        return preg_replace('~\s+~', ' ', $text) ?? $text;
    }
}
