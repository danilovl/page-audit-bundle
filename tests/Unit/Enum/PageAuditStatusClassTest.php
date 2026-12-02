<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditStatusClass;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditStatusClassTest extends TestCase
{
    #[DataProvider('provideTransKeyCases')]
    public function testTransKey(PageAuditStatusClass $statusClass, string $expected): void
    {
        $transKey = $statusClass->transKey();

        $this->assertSame($expected, $transKey);
    }

    /**
     * @param list<int> $matching
     * @param list<int> $notMatching
     */
    #[DataProvider('provideMatchesStatusCodeCases')]
    public function testMatchesStatusCode(
        PageAuditStatusClass $statusClass,
        array $matching,
        array $notMatching
    ): void {
        foreach ($matching as $statusCode) {
            $isMatching = $statusClass->matches($statusCode);
            $this->assertTrue($isMatching, (string) $statusCode);
        }

        foreach ($notMatching as $statusCode) {
            $isMatching = $statusClass->matches($statusCode);
            $this->assertFalse($isMatching, (string) $statusCode);
        }
    }

    public function testEachCodeHasOneClass(): void
    {
        foreach ([0, 200, 302, 404, 500, 503] as $statusCode) {
            $matchingClasses = array_filter(
                PageAuditStatusClass::cases(),
                static fn (PageAuditStatusClass $statusClass): bool => $statusClass->matches($statusCode)
            );

            $this->assertCount(1, $matchingClasses, (string) $statusCode);
        }
    }

    public static function provideTransKeyCases(): Generator
    {
        yield 'success' => [PageAuditStatusClass::SUCCESS, 'page_audit.status_class.2xx'];
        yield 'redirect' => [PageAuditStatusClass::REDIRECT, 'page_audit.status_class.3xx'];
        yield 'client error' => [PageAuditStatusClass::CLIENT_ERROR, 'page_audit.status_class.4xx'];
        yield 'server error' => [PageAuditStatusClass::SERVER_ERROR, 'page_audit.status_class.5xx'];
        yield 'failed' => [PageAuditStatusClass::FAILED, 'page_audit.status_class.failed'];
    }

    public static function provideMatchesStatusCodeCases(): Generator
    {
        yield 'success' => [
            PageAuditStatusClass::SUCCESS,
            [200, 204, 299],
            [0, 199, 300]
        ];
        yield 'redirect' => [
            PageAuditStatusClass::REDIRECT,
            [300, 302, 399],
            [299, 400]
        ];
        yield 'client error' => [
            PageAuditStatusClass::CLIENT_ERROR,
            [400, 404, 499],
            [399, 500]
        ];
        yield 'server error' => [
            PageAuditStatusClass::SERVER_ERROR,
            [500, 503, 599],
            [0, 499]
        ];
        yield 'failed' => [
            PageAuditStatusClass::FAILED,
            [0],
            [200, 500]
        ];
    }
}
