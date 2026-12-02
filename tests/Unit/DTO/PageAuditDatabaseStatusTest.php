<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabase,
    PageAuditDatabaseStatus
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditDatabaseStatusTest extends TestCase
{
    #[DataProvider('provideCanCopyCases')]
    public function testCanCopy(
        bool $isCopySource,
        bool $isConnected,
        bool $isSupported,
        bool $canCreate,
        ?string $error,
        bool $expected
    ): void {
        $database = $this->createDatabase(isCopySource: $isCopySource, isExisting: false);
        $status = new PageAuditDatabaseStatus(
            database: $database,
            isConnected: $isConnected,
            isSupported: $isSupported,
            canCreate: $canCreate,
            isSandboxConnected: false,
            error: $error
        );

        $this->assertSame($expected, $status->canCopy());
    }

    #[DataProvider('provideCanUseExistingCases')]
    public function testCanUseExisting(
        bool $isExisting,
        bool $isConnected,
        bool $expected
    ): void {
        $database = $this->createDatabase(isCopySource: false, isExisting: $isExisting);
        $status = new PageAuditDatabaseStatus(
            database: $database,
            isConnected: $isConnected,
            isSupported: true,
            canCreate: true,
            isSandboxConnected: false
        );

        $this->assertSame($expected, $status->canUseExisting());
    }

    #[DataProvider('provideCanUseSandboxCases')]
    public function testCanUseSandbox(
        bool $isCopySource,
        bool $isSandboxConnected,
        bool $expected
    ): void {
        $database = $this->createDatabase(isCopySource: $isCopySource, isExisting: false);
        $status = new PageAuditDatabaseStatus(
            database: $database,
            isConnected: false,
            isSupported: true,
            canCreate: true,
            isSandboxConnected: $isSandboxConnected
        );

        $this->assertSame($expected, $status->canUseSandbox());
    }

    public static function provideCanCopyCases(): Generator
    {
        yield 'all ok' => [true, true, true, true, null, true];
        yield 'not copy source' => [false, true, true, true, null, false];
        yield 'not connected' => [true, false, true, true, null, false];
        yield 'not supported' => [true, true, false, true, null, false];
        yield 'cannot create' => [true, true, true, false, null, false];
        yield 'error' => [true, true, true, true, 'Access denied', false];
    }

    public static function provideCanUseExistingCases(): Generator
    {
        yield 'existing connected' => [true, true, true];
        yield 'existing disconnected' => [true, false, false];
        yield 'not existing' => [false, true, false];
    }

    public static function provideCanUseSandboxCases(): Generator
    {
        yield 'sandbox connected' => [true, true, true];
        yield 'sandbox disconnected' => [true, false, false];
        yield 'not copy source' => [false, true, false];
    }

    private function createDatabase(bool $isCopySource, bool $isExisting): PageAuditDatabase
    {
        return new PageAuditDatabase(
            key: 'main',
            name: 'app_test',
            url: null,
            isCopySource: $isCopySource,
            sandboxName: 'app_test_page_audit',
            isExisting: $isExisting
        );
    }
}
