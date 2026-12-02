<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation;

use Closure;
use Symfony\Component\Messenger\{
    Envelope,
    MessageBusInterface
};
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

readonly class PageAuditSyncSender implements SenderInterface
{
    /**
     * @param Closure(): MessageBusInterface $busClosure
     */
    public function __construct(
        private Closure $busClosure,
        private string $transportName
    ) {}

    public function send(Envelope $envelope): Envelope
    {
        $bus = ($this->busClosure)();
        $receivedStamp = new ReceivedStamp($this->transportName);
        $receivedEnvelope = $envelope->with($receivedStamp);
        ob_start();

        try {
            $handledEnvelope = $bus->dispatch($receivedEnvelope);
        } finally {
            ob_end_clean();
        }

        return $handledEnvelope->withoutAll(ReceivedStamp::class);
    }
}
