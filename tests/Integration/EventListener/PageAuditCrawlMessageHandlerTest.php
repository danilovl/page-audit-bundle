<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\EventListener;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunDriver,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Factory\{
    PageAuditFindingFactory,
    PageAuditRunViewFactory,
    PageAuditSummaryFactory
};
use Danilovl\PageAuditBundle\MessageHandler\PageAuditCrawlMessageHandler;
use Danilovl\PageAuditBundle\Model\PageAuditCrawlMessage;
use Danilovl\PageAuditBundle\Service\{
    PageAuditCrawler,
    PageAuditDatabaseRegistry,
    PageAuditPreflightService,
    PageAuditProcessLauncher
};
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\{
    PageAuditKernelTestCase,
    RecordingMessageBus
};
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;

class PageAuditCrawlMessageHandlerTest extends PageAuditKernelTestCase
{
    private RecordingMessageBus $bus;

    private PageAuditCrawlMessageHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = new RecordingMessageBus;
        $crawler = $this->service(PageAuditCrawler::class);
        $facade = new PageAuditFacade(
            $crawler,
            $this->runStorage(),
            $this->service(PageAuditRunViewFactory::class),
            $this->service(PageAuditSettings::class),
            $this->service(PageAuditSummaryFactory::class),
            $this->bus,
            $this->service(PageAuditPreflightService::class),
            $this->service(PageAuditProcessLauncher::class),
            $this->service(PageAuditFindingFactory::class),
            $this->service(PageAuditDatabaseRegistry::class)
        );
        $this->handler = new PageAuditCrawlMessageHandler($crawler, $facade);
    }

    public function testUnknownRunDispatchesNothing(): void
    {
        $message = new PageAuditCrawlMessage('0123456789abcdef01234567');

        $this->handler->__invoke($message);

        $this->assertSame([], $this->bus->envelopes);
    }

    public function testFinishedRunDispatchesNextRun(): void
    {
        $finishedRun = $this->createRun();
        $nextRun = $this->createRun(
            status: PageAuditRunStatus::QUEUED,
            previousRunId: $finishedRun->id,
            driver: PageAuditRunDriver::WORKER,
            transport: 'async'
        );
        $message = new PageAuditCrawlMessage($finishedRun->id);

        $this->handler->__invoke($message);

        $this->assertCount(1, $this->bus->envelopes);
        $envelope = $this->bus->envelopes[0];
        $dispatchedMessage = $envelope->getMessage();
        $this->assertInstanceOf(PageAuditCrawlMessage::class, $dispatchedMessage);
        $this->assertSame($nextRun->id, $dispatchedMessage->runId);
        $transportStamp = $envelope->last(TransportNamesStamp::class);
        $this->assertInstanceOf(TransportNamesStamp::class, $transportStamp);
        $this->assertSame(['async'], $transportStamp->getTransportNames());
    }

    public function testPageDrivenNextRunIsNotDispatched(): void
    {
        $finishedRun = $this->createRun();
        $this->createRun(
            status: PageAuditRunStatus::QUEUED,
            previousRunId: $finishedRun->id
        );
        $message = new PageAuditCrawlMessage($finishedRun->id);

        $this->handler->__invoke($message);

        $this->assertSame([], $this->bus->envelopes);
    }

    public function testWaitingRunDispatchesNothing(): void
    {
        $runningRun = $this->createRun(status: PageAuditRunStatus::RUNNING);
        $waitingRun = $this->createRun(
            status: PageAuditRunStatus::QUEUED,
            previousRunId: $runningRun->id,
            driver: PageAuditRunDriver::WORKER,
            transport: 'async'
        );
        $message = new PageAuditCrawlMessage($waitingRun->id);

        $this->handler->__invoke($message);

        $this->assertSame([], $this->bus->envelopes);
        $storedRun = $this->runStorage()->get($waitingRun->id);
        $this->assertNotNull($storedRun);
        $this->assertSame(PageAuditRunStatus::QUEUED, $storedRun->status);
    }
}
