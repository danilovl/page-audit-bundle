<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationModes;
use Danilovl\PageAuditBundle\Service\PageAuditSignatureService;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditSignatureServiceTest extends TestCase
{
    private const string SECRET = 'test-secret';

    private const string REQUEST_ID = '0123456789abcdef01234567';

    private PageAuditSignatureService $service;

    protected function setUp(): void
    {
        $this->service = new PageAuditSignatureService(self::SECRET);
    }

    public function testCreateRequestIdIsHex(): void
    {
        $requestId = $this->service->createRequestId();
        $otherRequestId = $this->service->createRequestId();

        $this->assertMatchesRegularExpression('~^[a-f0-9]{24}$~', $requestId);
        $this->assertNotSame($requestId, $otherRequestId);
    }

    public function testSignedValueIsVerified(): void
    {
        $isolation = new PageAuditIsolationModes(['mailer' => 'memory']);
        $headerValue = $this->service->sign(
            requestId: self::REQUEST_ID,
            databaseReference: 'db:main',
            username: 'admin@example.com',
            isolation: $isolation
        );

        $signature = $this->service->verify($headerValue);

        $this->assertNotNull($signature);
        $this->assertSame(self::REQUEST_ID, $signature->requestId);
        $this->assertSame('db:main', $signature->databaseReference);
        $this->assertSame('admin@example.com', $signature->username);
        $this->assertSame(['mailer' => 'memory'], $signature->isolation->values);
    }

    public function testOptionalPartsAreEmpty(): void
    {
        $headerValue = $this->service->sign(self::REQUEST_ID);

        $signature = $this->service->verify($headerValue);

        $this->assertNotNull($signature);
        $this->assertNull($signature->databaseReference);
        $this->assertNull($signature->username);
        $this->assertTrue($signature->isolation->isEmpty());
    }

    public function testOtherSecretIsRejected(): void
    {
        $otherService = new PageAuditSignatureService('other-secret');
        $headerValue = $otherService->sign(self::REQUEST_ID, 'db:main');

        $signature = $this->service->verify($headerValue);

        $this->assertNull($signature);
    }

    public function testTamperedPayloadIsRejected(): void
    {
        $headerValue = $this->service->sign(self::REQUEST_ID, 'db:main');
        $tamperedValue = str_replace(self::REQUEST_ID, 'ffffffffffffffffffffffff', $headerValue);

        $signature = $this->service->verify($tamperedValue);

        $this->assertNull($signature);
    }

    #[DataProvider('provideMalformedValueRejectedCases')]
    public function testMalformedValueRejected(string $headerValue): void
    {
        $signature = $this->service->verify($headerValue);

        $this->assertNull($signature);
    }

    public function testExpiredValueIsRejected(): void
    {
        $expiresAt = time() - 10;
        $headerValue = $this->signPayload(self::REQUEST_ID, (string) $expiresAt, '');

        $signature = $this->service->verify($headerValue);

        $this->assertNull($signature);
    }

    public function testInvalidRequestIdIsRejected(): void
    {
        $expiresAt = time() + 100;
        $headerValue = $this->signPayload('NOT-HEX', (string) $expiresAt, '');

        $signature = $this->service->verify($headerValue);

        $this->assertNull($signature);
    }

    public function testNonStringIsolationIsSkipped(): void
    {
        $expiresAt = time() + 100;
        $isolationJson = '{"mailer":"memory","cache":1}';
        $encodedIsolation = $this->encode($isolationJson);
        $headerValue = $this->signPayload(self::REQUEST_ID, (string) $expiresAt, $encodedIsolation);

        $signature = $this->service->verify($headerValue);

        $this->assertNotNull($signature);
        $this->assertSame(['mailer' => 'memory'], $signature->isolation->values);
    }

    public static function provideMalformedValueRejectedCases(): Generator
    {
        yield 'empty' => [''];
        yield 'too few parts' => ['a.b.c'];
        yield 'too many parts' => ['a.b.c.d.e.f.g'];
        yield 'not a number' => ['0123456789abcdef01234567.soon....hash'];
    }

    private function signPayload(
        string $requestId,
        string $expiresAt,
        string $encodedIsolation
    ): string {
        $parts = [
            $requestId,
            $expiresAt,
            '',
            '',
            $encodedIsolation
        ];
        $payload = implode('.', $parts);
        $signature = hash_hmac('sha256', $payload, self::SECRET);

        return $payload . '.' . $signature;
    }

    private function encode(string $value): string
    {
        $encoded = base64_encode($value);
        $urlSafe = strtr($encoded, '+/', '-_');

        return mb_rtrim($urlSafe, '=');
    }
}
