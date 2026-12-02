<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\MessageHandler;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Model\PageAuditCrawlMessage;
use Danilovl\PageAuditBundle\Service\PageAuditCrawler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
readonly class PageAuditCrawlMessageHandler
{
    public function __construct(
        private PageAuditCrawler $pageAuditCrawler,
        private PageAuditFacade $pageAuditFacade
    ) {}

    public function __invoke(PageAuditCrawlMessage $message): void
    {
        $hasMore = $this->pageAuditCrawler->process($message->runId, true);
        $run = $this->pageAuditFacade->getRun($message->runId);
        $isWaiting = $run !== null && $this->pageAuditCrawler->isWaiting($run);

        if ($hasMore && !$isWaiting) {
            $this->pageAuditFacade->dispatch($message->runId);

            return;
        }

        if (!$hasMore) {
            $this->pageAuditFacade->dispatchNext($message->runId);
        }
    }
}
