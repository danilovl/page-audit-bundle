<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Isolation;

use Danilovl\HashidsBundle\Interfaces\HashidsServiceInterface;
use Danilovl\PageAuditBundle\Isolation\Integration\{
    PageAuditHashidsEncoder,
    PageAuditSqidsEncoder
};
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sqids\SqidsInterface;

class PageAuditEncoderTest extends TestCase
{
    public function testHashidsWithoutServiceIsNull(): void
    {
        $encoder = new PageAuditHashidsEncoder;

        $encoded = $encoder->encode('5');

        $this->assertNull($encoded);
    }

    public function testHashidsEncodesNumber(): void
    {
        $hashidsService = $this->createMock(HashidsServiceInterface::class);
        $hashidsService->expects($this->once())
            ->method('encode')
            ->with(42)
            ->willReturn('xYz');
        $encoder = new PageAuditHashidsEncoder($hashidsService);

        $encoded = $encoder->encode('42');

        $this->assertSame('xYz', $encoded);
    }

    public function testHashidsSkipsText(): void
    {
        $hashidsService = $this->createMock(HashidsServiceInterface::class);
        $hashidsService->expects($this->never())->method('encode');
        $encoder = new PageAuditHashidsEncoder($hashidsService);

        $encoded = $encoder->encode('abc');

        $this->assertNull($encoded);
    }

    public function testHashidsErrorIsNull(): void
    {
        $hashidsService = $this->createStub(HashidsServiceInterface::class);
        $hashidsService->method('encode')->willThrowException(new RuntimeException('Bad salt'));
        $encoder = new PageAuditHashidsEncoder($hashidsService);

        $encoded = $encoder->encode('42');

        $this->assertNull($encoded);
    }

    public function testSqidsWithoutServiceIsNull(): void
    {
        $encoder = new PageAuditSqidsEncoder;

        $encoded = $encoder->encode('5');

        $this->assertNull($encoded);
    }

    public function testSqidsEncodesNumber(): void
    {
        $sqids = $this->createMock(SqidsInterface::class);
        $sqids->expects($this->once())
            ->method('encode')
            ->with([42])
            ->willReturn('Uk');
        $encoder = new PageAuditSqidsEncoder($sqids);

        $encoded = $encoder->encode('42');

        $this->assertSame('Uk', $encoded);
    }

    public function testSqidsSkipsText(): void
    {
        $sqids = $this->createMock(SqidsInterface::class);
        $sqids->expects($this->never())->method('encode');
        $encoder = new PageAuditSqidsEncoder($sqids);

        $encoded = $encoder->encode('-1');

        $this->assertNull($encoded);
    }

    public function testSqidsErrorIsNull(): void
    {
        $sqids = $this->createStub(SqidsInterface::class);
        $sqids->method('encode')->willThrowException(new RuntimeException('Blocked'));
        $encoder = new PageAuditSqidsEncoder($sqids);

        $encoded = $encoder->encode('42');

        $this->assertNull($encoded);
    }
}
