<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Isolation;

use Danilovl\PageAuditBundle\Isolation\Integration\PageAuditMailerTransport;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditCollectorFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\{
    NullTransport,
    TransportInterface
};
use Symfony\Component\Mime\{
    Email,
    RawMessage
};

class PageAuditMailerTransportTest extends TestCase
{
    public function testInactiveCollectorSendsMail(): void
    {
        $email = $this->createEmail();
        $sentMessage = $this->createStub(SentMessage::class);
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())
            ->method('send')
            ->with($email)
            ->willReturn($sentMessage);
        $collector = new PageAuditCollector;
        $mailerTransport = new PageAuditMailerTransport($transport, $collector);

        $result = $mailerTransport->send($email);

        $this->assertSame($sentMessage, $result);
    }

    public function testRealModeSendsMail(): void
    {
        $email = $this->createEmail();
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())->method('send');
        $collector = PageAuditCollectorFactory::active(['mailer' => 'real']);
        $mailerTransport = new PageAuditMailerTransport($transport, $collector);

        $mailerTransport->send($email);

        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame([], $effects);
    }

    public function testRecordsEmail(): void
    {
        $email = $this->createEmail();
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->never())->method('send');
        $collector = PageAuditCollectorFactory::active();
        $mailerTransport = new PageAuditMailerTransport($transport, $collector);

        $result = $mailerTransport->send($email);

        $this->assertNull($result);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame(['Mail: Welcome → first@example.com, second@example.com'], $effects);
    }

    public function testRecordsRawMessage(): void
    {
        $message = new RawMessage('raw body');
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->never())->method('send');
        $collector = PageAuditCollectorFactory::active(['mailer' => 'record']);
        $mailerTransport = new PageAuditMailerTransport($transport, $collector);

        $mailerTransport->send($message);

        $effects = $collector->finish(null, null)->simulatedEffects;
        $expectedEffect = 'Mail: ' . RawMessage::class;
        $this->assertSame([$expectedEffect], $effects);
    }

    public function testSendsToDsn(): void
    {
        $email = $this->createEmail();
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->never())->method('send');
        $isolation = [
            'mailer' => 'dsn',
            'mailer_dsn' => 'null://null'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $mailerTransport = new PageAuditMailerTransport($transport, $collector);

        $result = $mailerTransport->send($email);

        $this->assertInstanceOf(SentMessage::class, $result);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame(['Mail: sent to null://null'], $effects);
    }

    public function testDsnModeWithoutAddressRecords(): void
    {
        $email = $this->createEmail();
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->never())->method('send');
        $collector = PageAuditCollectorFactory::active(['mailer' => 'dsn']);
        $mailerTransport = new PageAuditMailerTransport($transport, $collector);

        $result = $mailerTransport->send($email);

        $this->assertNull($result);
    }

    public function testNameOfInnerTransport(): void
    {
        $transport = new NullTransport;
        $collector = new PageAuditCollector;
        $mailerTransport = new PageAuditMailerTransport($transport, $collector);

        $name = (string) $mailerTransport;

        $this->assertSame('null://', $name);
    }

    private function createEmail(): Email
    {
        return new Email()
            ->from('app@example.com')
            ->to('first@example.com', 'second@example.com')
            ->subject('Welcome')
            ->text('Hello');
    }
}
