<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditViewMode;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditViewModeTest extends TestCase
{
    #[DataProvider('provideViewModeValuesCases')]
    public function testViewModeValues(
        PageAuditViewMode $viewMode,
        string $transKey,
        bool $isGrouped
    ): void {
        $actualTransKey = $viewMode->transKey();
        $actualIsGrouped = $viewMode->isGrouped();

        $this->assertSame($transKey, $actualTransKey);
        $this->assertSame($isGrouped, $actualIsGrouped);
    }

    public static function provideViewModeValuesCases(): Generator
    {
        yield 'pages' => [PageAuditViewMode::PAGES, 'page_audit.view_mode.pages', false];
        yield 'routes' => [PageAuditViewMode::ROUTES, 'page_audit.view_mode.routes', true];
        yield 'sections' => [PageAuditViewMode::SECTIONS, 'page_audit.view_mode.sections', true];
    }
}
