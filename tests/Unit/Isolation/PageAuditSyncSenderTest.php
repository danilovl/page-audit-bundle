<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Isolation;

use Danilovl\PageAuditBundle\Isolation\{
    PageAuditDropSender,
    PageAuditSyncSender
};
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\RecordingMessageBus;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Messenger\{
    Envelope,
    MessageBus,
    MessageBusInterface
};
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Stamp\{
    DelayStamp,
    HandledStamp,
    ReceivedStamp
};

class PageAuditSyncSenderTest extends TestCase
{
    public function testDispatchesAsReceived(): void
    {
        $bus = new RecordingMessageBus;
        $sender = new PageAuditSyncSender(static fn (): MessageBusInterface => $bus, 'async');
        $message = new stdClass;
        $envelope = new Envelope($message);

        $result = $sender->send($envelope);

        $this->assertCount(1, $bus->envelopes);
        $receivedStamp = $bus->envelopes[0]->last(ReceivedStamp::class);
        $this->assertInstanceOf(ReceivedStamp::class, $receivedStamp);
        $this->assertSame('async', $receivedStamp->getTransportName());
        $resultReceivedStamp = $result->last(ReceivedStamp::class);
        $this->assertNull($resultReceivedStamp);
        $handledStamp = $result->last(HandledStamp::class);
        $this->assertInstanceOf(HandledStamp::class, $handledStamp);
    }

    public function testHandlerOutputIsDiscarded(): void
    {
        $handledMessages = [];
        $handler = static function (stdClass $message) use (&$handledMessages): string {
            $handledMessages[] = $message;
            echo 'handler output';

            return 'done';
        };
        $handlers = [
            stdClass::class => [$handler]
        ];
        $handlersLocator = new HandlersLocator($handlers);
        $middleware = new HandleMessageMiddleware($handlersLocator);
        $bus = new MessageBus([$middleware]);
        $sender = new PageAuditSyncSender(static fn (): MessageBusInterface => $bus, 'async');
        $message = new stdClass;
        $envelope = new Envelope($message);

        $result = $sender->send($envelope);

        $this->expectOutputString('');
        $this->assertSame([$message], $handledMessages);
        $handledStamp = $result->last(HandledStamp::class);
        $this->assertInstanceOf(HandledStamp::class, $handledStamp);
        $this->assertSame('done', $handledStamp->getResult());
    }

    public function testDropSenderReturnsEnvelope(): void
    {
        $sender = new PageAuditDropSender;
        $message = new stdClass;
        $delayStamp = new DelayStamp(1_000);
        $envelope = new Envelope($message, [$delayStamp]);

        $result = $sender->send($envelope);

        $this->assertSame($envelope, $result);
    }
}
