<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Isolation;

use Danilovl\PageAuditBundle\Isolation\{
    PageAuditDropSender,
    PageAuditSendersLocator,
    PageAuditSyncSender
};
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\{
    PageAuditCollectorFactory,
    RecordingMessageBus
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Sender\{
    SenderInterface,
    SendersLocatorInterface
};
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\Sync\SyncTransport;
use Symfony\Component\Messenger\Transport\{
    TransportFactoryInterface,
    TransportInterface
};

class PageAuditSendersLocatorTest extends TestCase
{
    private SenderInterface $asyncSender;

    private SyncTransport $syncTransport;

    private SenderInterface $auditTransport;

    private RecordingMessageBus $bus;

    protected function setUp(): void
    {
        $this->asyncSender = $this->createStub(SenderInterface::class);
        $this->auditTransport = $this->createStub(SenderInterface::class);
        $this->bus = new RecordingMessageBus;
        $this->syncTransport = new SyncTransport($this->bus);
    }

    public function testInactiveCollectorKeepsSenders(): void
    {
        $collector = new PageAuditCollector;
        $locator = $this->createLocator($collector);

        $senders = $this->senders($locator);

        $this->assertSame($this->asyncSender, $senders['async']);
        $this->assertSame($this->syncTransport, $senders['sync']);
    }

    public function testRealModeKeepsSenders(): void
    {
        $collector = PageAuditCollectorFactory::active(['messenger' => 'real']);
        $locator = $this->createLocator($collector);

        $senders = $this->senders($locator);

        $this->assertSame($this->asyncSender, $senders['async']);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame([], $effects);
    }

    /**
     * @param class-string<SenderInterface> $expectedClass
     */
    #[DataProvider('provideReplacesAsyncSenderCases')]
    public function testReplacesAsyncSender(string $mode, string $expectedClass): void
    {
        $collector = PageAuditCollectorFactory::active(['messenger' => $mode]);
        $locator = $this->createLocator($collector);

        $senders = $this->senders($locator);

        $this->assertInstanceOf($expectedClass, $senders['async']);
        $this->assertSame($this->syncTransport, $senders['sync']);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $expectedEffect = 'Messenger: stdClass → async (' . $mode . ')';
        $this->assertSame([$expectedEffect], $effects);
    }

    public function testAutoModeHandlesInProcess(): void
    {
        $collector = PageAuditCollectorFactory::active();
        $locator = $this->createLocator($collector);

        $senders = $this->senders($locator);

        $this->assertInstanceOf(PageAuditSyncSender::class, $senders['async']);
        $message = new stdClass;
        $envelope = new Envelope($message);
        $senders['async']->send($envelope);
        $this->assertCount(1, $this->bus->envelopes);
    }

    public function testTransportModeUsesTarget(): void
    {
        $isolation = [
            'messenger' => 'transport',
            'messenger_transport' => 'audit'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $locator = $this->createLocator($collector);

        $senders = $this->senders($locator);

        $this->assertSame($this->auditTransport, $senders['async']);
    }

    public function testUnknownTargetDropsMessage(): void
    {
        $isolation = [
            'messenger' => 'transport',
            'messenger_transport' => 'missing'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $locator = $this->createLocator($collector);

        $senders = $this->senders($locator);

        $this->assertInstanceOf(PageAuditDropSender::class, $senders['async']);
    }

    public function testDsnModeWithoutFactoryDrops(): void
    {
        $isolation = [
            'messenger' => 'dsn',
            'messenger_dsn' => 'in-memory://'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $locator = $this->createLocator($collector);

        $senders = $this->senders($locator);

        $this->assertInstanceOf(PageAuditDropSender::class, $senders['async']);
    }

    public function testDsnModeCreatesTransportOnce(): void
    {
        $isolation = [
            'messenger' => 'dsn',
            'messenger_dsn' => 'amqp://audit'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $transport = $this->createStub(TransportInterface::class);
        $serializer = $this->createStub(SerializerInterface::class);
        $transportFactory = $this->createMock(TransportFactoryInterface::class);
        $transportFactory->expects($this->once())
            ->method('createTransport')
            ->with('amqp://audit', [], $serializer)
            ->willReturn($transport);
        $locator = $this->createLocator($collector, $transportFactory, $serializer);

        $firstSenders = $this->senders($locator);
        $secondSenders = $this->senders($locator);

        $this->assertSame($transport, $firstSenders['async']);
        $this->assertSame($transport, $secondSenders['async']);
    }

    public static function provideReplacesAsyncSenderCases(): Generator
    {
        yield 'sandbox' => ['sandbox', PageAuditSyncSender::class];
        yield 'drop' => ['drop', PageAuditDropSender::class];
        yield 'dsn without address' => ['dsn', PageAuditDropSender::class];
        yield 'transport without name' => ['transport', PageAuditDropSender::class];
    }

    /**
     * @param TransportFactoryInterface<TransportInterface>|null $transportFactory
     */
    private function createLocator(
        PageAuditCollector $collector,
        ?TransportFactoryInterface $transportFactory = null,
        ?SerializerInterface $serializer = null
    ): PageAuditSendersLocator {
        $senders = [
            'async' => $this->asyncSender,
            'sync' => $this->syncTransport
        ];
        $innerLocator = $this->createStub(SendersLocatorInterface::class);
        $innerLocator->method('getSenders')->willReturn($senders);
        $auditTransport = $this->auditTransport;
        $transports = new ServiceLocator(['audit' => static fn (): SenderInterface => $auditTransport]);
        $bus = $this->bus;

        return new PageAuditSendersLocator(
            $innerLocator,
            $collector,
            static fn (): RecordingMessageBus => $bus,
            $transports,
            $transportFactory,
            $serializer
        );
    }

    /**
     * @return array<string, SenderInterface>
     */
    private function senders(PageAuditSendersLocator $locator): array
    {
        $message = new stdClass;
        $envelope = new Envelope($message);
        $senders = $locator->getSenders($envelope);
        $result = [];
        foreach ($senders as $name => $sender) {
            $transportName = (string) $name;
            $result[$transportName] = $sender;
        }

        return $result;
    }
}
