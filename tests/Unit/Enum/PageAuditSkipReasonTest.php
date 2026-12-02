<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditSkipReason;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditSkipReasonTest extends TestCase
{
    #[DataProvider('provideReasonValuesCases')]
    public function testReasonValues(
        PageAuditSkipReason $reason,
        string $transKey,
        bool $isRetryable
    ): void {
        $actualTransKey = $reason->transKey();
        $actualIsRetryable = $reason->isRetryable();

        $this->assertSame($transKey, $actualTransKey);
        $this->assertSame($isRetryable, $actualIsRetryable);
    }

    public static function provideReasonValuesCases(): Generator
    {
        yield 'no parameters' => [PageAuditSkipReason::NO_PARAMETERS, 'page_audit.skip.no_parameters', true];
        yield 'no records' => [PageAuditSkipReason::NO_RECORDS, 'page_audit.skip.no_records', true];
        yield 'not found' => [PageAuditSkipReason::NOT_FOUND, 'page_audit.skip.not_found', true];
        yield 'bad request' => [PageAuditSkipReason::BAD_REQUEST, 'page_audit.skip.bad_request', false];
        yield 'limit' => [PageAuditSkipReason::LIMIT, 'page_audit.skip.limit', false];
        yield 'forbidden' => [PageAuditSkipReason::FORBIDDEN, 'page_audit.skip.forbidden', true];
        yield 'role' => [PageAuditSkipReason::ROLE, 'page_audit.skip.role', false];
        yield 'error' => [PageAuditSkipReason::ERROR, 'page_audit.skip.error', false];
        yield 'csrf' => [PageAuditSkipReason::CSRF, 'page_audit.skip.csrf', false];
    }
}
