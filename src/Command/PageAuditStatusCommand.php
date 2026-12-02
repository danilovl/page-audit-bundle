<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Command;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditConsoleReporter;
use Symfony\Component\Console\Attribute\{
    AsCommand,
    Option
};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'page-audit:status', description: 'Show the progress and the result of the latest page audit runs')]
readonly class PageAuditStatusCommand
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditConsoleReporter $pageAuditConsoleReporter
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Number of runs to show')]
        int $limit = 10,
        #[Option(description: 'List requests that returned 4xx, 5xx or failed')]
        bool $problems = false,
        #[Option(description: 'List routes that were not opened and why')]
        bool $skipped = false,
        #[Option(description: 'Width of the error column')]
        int $width = 110
    ): int {
        $runs = $this->pageAuditFacade->listRuns();
        $runs = array_slice($runs, 0, max($limit, 1));
        $runs = array_reverse($runs);
        $this->pageAuditConsoleReporter->runs($io, $runs);

        if ($skipped) {
            $this->pageAuditConsoleReporter->skipped($io, $runs, $width);
        }

        if ($problems) {
            $this->pageAuditConsoleReporter->problems($io, $runs, $width);
        }

        return Command::SUCCESS;
    }
}
