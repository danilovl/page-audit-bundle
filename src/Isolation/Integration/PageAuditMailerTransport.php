<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation\Integration;

use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Symfony\Component\Mailer\{Envelope, SentMessage};
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\{
    Address,
    Email,
    RawMessage
};

readonly class PageAuditMailerTransport implements TransportInterface
{
    public function __construct(
        private TransportInterface $transport,
        private PageAuditCollector $pageAuditCollector
    ) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $isActive = $this->pageAuditCollector->isActive();
        $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::MAILER);

        if (!$isActive || $mode === PageAuditIsolationKey::MODE_REAL) {
            return $this->transport->send($message, $envelope);
        }

        $dsn = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_MAILER_DSN);
        $isDsn = $mode === PageAuditIsolationKey::MODE_DSN && $dsn !== '';
        if ($isDsn) {
            $effect = 'sent to ' . $dsn;
            $this->pageAuditCollector->addSimulatedEffect('Mail', $effect);
            $dsnTransport = Transport::fromDsn($dsn);

            return $dsnTransport->send($message, $envelope);
        }

        $detail = $message::class;

        if ($message instanceof Email) {
            $recipients = array_map(static fn (Address $address): string => $address->getAddress(), $message->getTo());
            $detail = ($message->getSubject() ?? '') . ' → ' . implode(', ', $recipients);
        }

        $this->pageAuditCollector->addSimulatedEffect('Mail', $detail);

        return null;
    }

    public function __toString(): string
    {
        return (string) $this->transport;
    }
}
