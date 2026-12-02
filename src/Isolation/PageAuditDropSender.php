<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

readonly class PageAuditDropSender implements SenderInterface
{
    public function send(Envelope $envelope): Envelope
    {
        return $envelope;
    }
}
