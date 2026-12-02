<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Command;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditCrawler;
use Symfony\Component\Console\Attribute\{
    Argument,
    AsCommand
};
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'page-audit:process', description: 'Process a started page audit run and the runs chained to it in this process (used by the start form when no Messenger worker is running)')]
readonly class PageAuditProcessCommand
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditCrawler $pageAuditCrawler
    ) {}

    public function __invoke(#[Argument(description: 'Id of the run')] string $runId): int
    {
        $currentRunId = $runId;
        while ($currentRunId !== null) {
            $hasMore = true;
            while ($hasMore) {
                $hasMore = $this->pageAuditCrawler->process($currentRunId, true);
            }

            $currentRunId = $this->pageAuditFacade->findNextRunId($currentRunId);
        }

        return Command::SUCCESS;
    }
}
