<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\HttpSupport;

use Symfony\Component\Messenger\{
    Envelope,
    MessageBusInterface
};
use Symfony\Component\Messenger\Stamp\HandledStamp;

class RecordingMessageBus implements MessageBusInterface
{
    /**
     * @var list<Envelope>
     */
    public array $envelopes = [];

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $envelope = Envelope::wrap($message, $stamps);
        $this->envelopes[] = $envelope;
        $handledStamp = new HandledStamp('handled', 'recording');

        return $envelope->with($handledStamp);
    }
}
