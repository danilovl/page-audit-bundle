<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\Helper\PageAuditResponseHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditResponseHelperTest extends TestCase
{
    public function testFailedResponseHasError(): void
    {
        $response = PageAuditResponseHelper::failed('Connection refused');

        $this->assertSame(0, $response->statusCode);
        $this->assertSame('', $response->contentType);
        $this->assertNull($response->location);
        $this->assertSame([], $response->setCookies);
        $this->assertSame('', $response->body);
        $this->assertSame(0.0, $response->totalMs);
        $this->assertSame(0.0, $response->ttfbMs);
        $this->assertSame('Connection refused', $response->error);
        $this->assertFalse($response->isSessionUsed);
    }

    public function testCreateReadsFirstHeaders(): void
    {
        $headers = [
            'content-type' => ['text/html; charset=UTF-8', 'text/plain'],
            'location' => ['/login', '/other'],
            'set-cookie' => ['a=1', 'b=2']
        ];

        $response = PageAuditResponseHelper::create(
            statusCode: 302,
            headers: $headers,
            body: '<html></html>',
            totalMs: 12.5,
            ttfbMs: 3.25,
            isSessionUsed: true
        );

        $this->assertSame(302, $response->statusCode);
        $this->assertSame('text/html; charset=UTF-8', $response->contentType);
        $this->assertSame('/login', $response->location);
        $this->assertSame(['a=1', 'b=2'], $response->setCookies);
        $this->assertSame('<html></html>', $response->body);
        $this->assertSame(12.5, $response->totalMs);
        $this->assertSame(3.25, $response->ttfbMs);
        $this->assertNull($response->error);
        $this->assertTrue($response->isSessionUsed);
    }

    public function testCreateWithoutHeaders(): void
    {
        $response = PageAuditResponseHelper::create(
            statusCode: 200,
            headers: [],
            body: '',
            totalMs: 1.0,
            ttfbMs: 0.5,
            isSessionUsed: false
        );

        $this->assertSame('', $response->contentType);
        $this->assertNull($response->location);
        $this->assertSame([], $response->setCookies);
        $this->assertFalse($response->isSessionUsed);
    }

    #[DataProvider('provideMillisecondsConvertsCases')]
    public function testMillisecondsConverts(mixed $seconds, float $expected): void
    {
        $milliseconds = PageAuditResponseHelper::milliseconds($seconds);

        $this->assertSame($expected, $milliseconds);
    }

    public static function provideMillisecondsConvertsCases(): Generator
    {
        yield 'float' => [0.123_4, 123.4];
        yield 'rounded' => [0.001_234_5, 1.23];
        yield 'integer' => [2, 2_000.0];
        yield 'numeric string' => ['0.5', 500.0];
        yield 'zero' => [0, 0.0];
        yield 'text' => ['abc', 0.0];
        yield 'null' => [null, 0.0];
        yield 'array' => [
            [1],
            0.0
        ];
    }
}
