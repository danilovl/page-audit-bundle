<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Command;

use Danilovl\PageAuditBundle\Command\Input\PageAuditRunInput;
use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Factory\PageAuditStartRequestFactory;
use Danilovl\PageAuditBundle\Service\{
    PageAuditConsoleReporter,
    PageAuditCrawler
};
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\{
    AsCommand,
    MapInput
};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'page-audit:run', description: 'Copy the database, open all pages and API endpoints, send forms and POST requests to the copy and build a performance report')]
readonly class PageAuditRunCommand
{
    public function __construct(
        private PageAuditStartRequestFactory $pageAuditStartRequestFactory,
        private PageAuditFacade $pageAuditFacade,
        private PageAuditCrawler $pageAuditCrawler,
        private PageAuditConsoleReporter $pageAuditConsoleReporter
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] PageAuditRunInput $input): int
    {
        try {
            $startRequest = $this->pageAuditStartRequestFactory->fromConsole($input);
        } catch (InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        }

        $result = Command::SUCCESS;
        $runs = $this->pageAuditFacade->createRuns($startRequest);
        foreach ($runs as $run) {
            $runResult = $this->process($io, $run->id);
            $result = $runResult === Command::SUCCESS ? $result : $runResult;
        }

        return $result;
    }

    private function process(SymfonyStyle $io, string $runId): int
    {
        $hasMore = true;
        $isAnnounced = false;
        while ($hasMore) {
            $hasMore = $this->pageAuditCrawler->process($runId, true);
            $run = $this->pageAuditFacade->getRun($runId);
            if ($run === null) {
                return Command::FAILURE;
            }

            if (!$isAnnounced && $run->username !== '') {
                $this->pageAuditConsoleReporter->announce($io, $run);
                $isAnnounced = true;
            }

            $this->pageAuditConsoleReporter->progress($io, $run);
        }

        $finishedRun = $this->pageAuditFacade->getRun($runId);
        if ($finishedRun === null) {
            return Command::FAILURE;
        }

        $this->pageAuditConsoleReporter->result($io, $finishedRun);

        return Command::SUCCESS;
    }
}
