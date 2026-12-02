<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\EventListener;

use Danilovl\PageAuditBundle\Service\PageAuditWorkerMonitor;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\{
    WorkerRunningEvent,
    WorkerStartedEvent
};

readonly class PageAuditWorkerListener
{
    public function __construct(private PageAuditWorkerMonitor $pageAuditWorkerMonitor) {}

    #[AsEventListener]
    public function onStarted(WorkerStartedEvent $event): void
    {
        $transportNames = $event->getWorker()->getMetadata()->getTransportNames();
        $this->beat($transportNames);
    }

    #[AsEventListener]
    public function onRunning(WorkerRunningEvent $event): void
    {
        $transportNames = $event->getWorker()->getMetadata()->getTransportNames();
        $this->beat($transportNames);
    }

    /**
     * @param array<int|string, string> $transportNames
     */
    private function beat(array $transportNames): void
    {
        foreach ($transportNames as $transportName) {
            $this->pageAuditWorkerMonitor->beat($transportName);
        }
    }
}
