<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation;

use Closure;
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\{
    Envelope,
    MessageBusInterface
};
use Symfony\Component\Messenger\Transport\Sender\{
    SenderInterface,
    SendersLocatorInterface
};
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\{
    TransportFactoryInterface,
    TransportInterface
};
use Symfony\Component\Messenger\Transport\Sync\SyncTransport;

class PageAuditSendersLocator implements SendersLocatorInterface
{
    /**
     * @var array<string, SenderInterface>
     */
    private array $dsnSenders = [];

    /**
     * @param Closure(): MessageBusInterface $busClosure
     * @param TransportFactoryInterface<TransportInterface>|null $transportFactory
     */
    public function __construct(
        private readonly SendersLocatorInterface $sendersLocator,
        private readonly PageAuditCollector $pageAuditCollector,
        private readonly Closure $busClosure,
        private readonly ContainerInterface $transports,
        private readonly ?TransportFactoryInterface $transportFactory = null,
        private readonly ?SerializerInterface $serializer = null
    ) {}

    public function getSenders(Envelope $envelope): iterable
    {
        $senders = $this->sendersLocator->getSenders($envelope);
        $isActive = $this->pageAuditCollector->isActive();
        $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::MESSENGER);

        if (!$isActive || $mode === PageAuditIsolationKey::MODE_REAL) {
            return $senders;
        }

        $message = $envelope->getMessage();
        $auditSenders = [];
        foreach ($senders as $name => $sender) {
            $transportName = (string) $name;

            if ($sender instanceof SyncTransport) {
                $auditSenders[$transportName] = $sender;

                continue;
            }

            $auditSender = $this->auditSender($mode, $transportName);
            $detail = $message::class . ' → ' . $transportName . ' (' . $mode . ')';
            $this->pageAuditCollector->addSimulatedEffect('Messenger', $detail);
            $auditSenders[$transportName] = $auditSender;
        }

        return $auditSenders;
    }

    private function auditSender(string $mode, string $transportName): SenderInterface
    {
        if ($mode === PageAuditIsolationKey::MODE_DROP) {
            return new PageAuditDropSender;
        }

        if ($mode === PageAuditIsolationKey::MODE_DSN) {
            $dsn = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_MESSENGER_DSN);

            return $this->dsnSender($dsn);
        }

        if ($mode === PageAuditIsolationKey::MODE_TRANSPORT) {
            $targetName = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_MESSENGER_TRANSPORT);
            $hasTarget = $targetName !== '' && $this->transports->has($targetName);
            if (!$hasTarget) {
                return new PageAuditDropSender;
            }

            $target = $this->transports->get($targetName);

            return $target instanceof SenderInterface ? $target : new PageAuditDropSender;
        }

        return new PageAuditSyncSender($this->busClosure, $transportName);
    }

    private function dsnSender(string $dsn): SenderInterface
    {
        if ($dsn === '' || $this->transportFactory === null || $this->serializer === null) {
            return new PageAuditDropSender;
        }

        if (isset($this->dsnSenders[$dsn])) {
            return $this->dsnSenders[$dsn];
        }

        $this->dsnSenders[$dsn] = $this->transportFactory->createTransport($dsn, [], $this->serializer);

        return $this->dsnSenders[$dsn];
    }
}
