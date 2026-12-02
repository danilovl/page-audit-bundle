<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditPage,
    PageAuditRun,
    PageAuditRunFilter,
    PageAuditSkippedRoute
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditSkipReason,
    PageAuditStatusClass
};
use Danilovl\PageAuditBundle\Factory\{
    PageAuditRunViewFactory,
    PageAuditSummaryFactory
};
use Danilovl\PageAuditBundle\Helper\PageAuditFormatHelper;
use Symfony\Component\Console\Style\SymfonyStyle;

readonly class PageAuditConsoleReporter
{
    private const int TOP_LIMIT = 20;

    private const int CLIENT_ERROR_MIN = 400;

    private const int PATH_WIDTH = 70;

    private const array PAGE_HEADERS = ['Grade', 'Method', 'Status', 'Time', 'Queries', 'Repeat', 'Memory', 'Size', 'URL'];

    private const array RUN_HEADERS = ['Id', 'Created', 'Role', 'User', 'Status', 'Phase', 'Done', 'Pages', 'Good', 'Warn', 'Crit', '2xx', '3xx', '4xx', '5xx', 'Fail', 'Not for role', 'Error'];

    public function __construct(
        private PageAuditRunViewFactory $pageAuditRunViewFactory,
        private PageAuditSummaryFactory $pageAuditSummaryFactory
    ) {}

    public function announce(SymfonyStyle $io, PageAuditRun $run): void
    {
        $database = $run->isDatabaseCopied ? $run->sourceDatabase . ' → ' . $run->sandboxDatabase : (string) $run->sandboxDatabase;
        $role = $run->role === null ? '' : ' (' . $run->role . ')';
        $message = sprintf('Run %s as %s%s: %s, database %s, %d parallel requests.', $run->id, $run->username, $role, $run->baseUrl, $database, $run->concurrency);
        $io->info($message);
    }

    public function progress(SymfonyStyle $io, PageAuditRun $run): void
    {
        $progress = sprintf('%s: %d of %d requests.', $run->phase->value, $run->getDoneCount(), $run->getTotalCount());
        $io->writeln($progress);
    }

    public function result(SymfonyStyle $io, PageAuditRun $run): void
    {
        if ($run->error !== null) {
            $io->error($run->error);
        }

        $runFilter = new PageAuditRunFilter;
        $view = $this->pageAuditRunViewFactory->create($run, $runFilter);
        $topPages = array_slice($view->pages, 0, self::TOP_LIMIT);
        $rows = array_map($this->pageRow(...), $topPages);
        $io->table(self::PAGE_HEADERS, $rows);

        $summary = $view->summary;
        $median = PageAuditFormatHelper::milliseconds($summary->medianMs);
        $p95 = PageAuditFormatHelper::milliseconds($summary->p95Ms);
        $message = sprintf(
            '%s: %d requests (%d API), %d routes not opened, good %d, warning %d, critical %d; median %s, p95 %s, queries %d.',
            $run->status->value,
            $summary->pageCount,
            $summary->apiCount,
            count($run->skippedRoutes),
            $summary->goodCount,
            $summary->warningCount,
            $summary->criticalCount,
            $median,
            $p95,
            $summary->totalQueries
        );
        $io->success($message);
    }

    /**
     * @param list<PageAuditRun> $runs
     */
    public function runs(SymfonyStyle $io, array $runs): void
    {
        $rows = array_map($this->runRow(...), $runs);
        $io->table(self::RUN_HEADERS, $rows);
    }

    /**
     * @param list<PageAuditRun> $runs
     */
    public function problems(
        SymfonyStyle $io,
        array $runs,
        int $width
    ): void {
        foreach ($runs as $run) {
            $rows = [];
            foreach ($run->pages as $page) {
                $isProblem = $page->statusCode === 0 || $page->statusCode >= self::CLIENT_ERROR_MIN;
                if (!$isProblem) {
                    continue;
                }

                $message = $page->errorMessage ?? $page->error ?? $page->responseExcerpt ?? '';
                $message = preg_replace('~\s+~', ' ', $message) ?? $message;
                $rows[] = [$page->method, $page->statusCode, $page->route, mb_substr($page->url, 0, self::PATH_WIDTH), mb_substr($message, 0, $width)];
            }

            $title = sprintf('%s %s (%s): %d problems', $run->id, $run->role ?? '', $run->username, count($rows));
            $io->section($title);
            $io->table(['Method', 'Status', 'Route', 'URL', 'Error'], $rows);
        }
    }

    /**
     * @param list<PageAuditRun> $runs
     */
    public function skipped(
        SymfonyStyle $io,
        array $runs,
        int $width
    ): void {
        foreach ($runs as $run) {
            $rows = array_map(
                static fn (PageAuditSkippedRoute $route): array => [$route->method, $route->reason->value, $route->route, mb_substr($route->path, 0, self::PATH_WIDTH), mb_substr($route->detail, 0, $width)],
                $run->skippedRoutes
            );
            $title = sprintf('%s %s (%s): %d not opened', $run->id, $run->role ?? '', $run->username, count($rows));
            $io->section($title);
            $io->table(['Method', 'Reason', 'Route', 'URL', 'Detail'], $rows);
        }
    }

    /**
     * @return list<int|string>
     */
    private function pageRow(PageAuditPage $page): array
    {
        return [
            $page->grade->value,
            $page->method,
            $page->statusCode,
            PageAuditFormatHelper::milliseconds($page->totalMs),
            $page->queryCount,
            $page->maxQueryRepeat,
            PageAuditFormatHelper::bytes($page->memoryPeakBytes),
            PageAuditFormatHelper::bytes($page->sizeBytes),
            $page->url
        ];
    }

    /**
     * @return list<int|string>
     */
    private function runRow(PageAuditRun $run): array
    {
        $summary = $this->pageAuditSummaryFactory->create($run->pages);
        $classCounts = [];
        foreach (PageAuditStatusClass::cases() as $statusClass) {
            $matchedPages = array_filter($run->pages, static fn (PageAuditPage $page): bool => $statusClass->matches($page->statusCode));
            $classCounts[] = count($matchedPages);
        }

        $roleSkipped = array_filter($run->skippedRoutes, static fn (PageAuditSkippedRoute $route): bool => $route->reason === PageAuditSkipReason::ROLE);
        $doneText = $run->getDoneCount() . '/' . $run->getTotalCount();

        return [
            mb_substr($run->id, 0, 8),
            $run->createdAt->format('d.m H:i'),
            $run->role ?? '—',
            $run->username === '' ? '—' : $run->username,
            $run->status->value,
            $run->phase->value,
            $doneText,
            $summary->pageCount,
            $summary->goodCount,
            $summary->warningCount,
            $summary->criticalCount,
            ...$classCounts,
            count($roleSkipped),
            mb_substr($run->error ?? '', 0, 60)
        ];
    }
}
