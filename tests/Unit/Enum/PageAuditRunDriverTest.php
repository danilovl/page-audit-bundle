<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditRunDriver;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunDriverTest extends TestCase
{
    #[DataProvider('provideDriverValuesCases')]
    public function testDriverValues(
        PageAuditRunDriver $driver,
        bool $isPage,
        string $transKey,
        string $helpKey
    ): void {
        $actualIsPage = $driver->isPage();
        $actualTransKey = $driver->transKey();
        $actualHelpKey = $driver->helpKey();

        $this->assertSame($isPage, $actualIsPage);
        $this->assertSame($transKey, $actualTransKey);
        $this->assertSame($helpKey, $actualHelpKey);
    }

    public static function provideDriverValuesCases(): Generator
    {
        yield 'worker' => [PageAuditRunDriver::WORKER, false, 'page_audit.driver.worker', 'page_audit.driver.worker_help'];
        yield 'process' => [PageAuditRunDriver::PROCESS, false, 'page_audit.driver.process', 'page_audit.driver.process_help'];
        yield 'page' => [PageAuditRunDriver::PAGE, true, 'page_audit.driver.page', 'page_audit.driver.page_help'];
    }
}
