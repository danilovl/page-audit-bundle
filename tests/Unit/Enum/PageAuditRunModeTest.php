<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditRunMode;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditRunModeTest extends TestCase
{
    #[DataProvider('provideModeValuesCases')]
    public function testModeValues(
        PageAuditRunMode $mode,
        string $transKey,
        bool $isSimulation
    ): void {
        $actualTransKey = $mode->transKey();
        $actualIsSimulation = $mode->isSimulation();

        $this->assertSame($transKey, $actualTransKey);
        $this->assertSame($isSimulation, $actualIsSimulation);
    }

    public static function provideModeValuesCases(): Generator
    {
        yield 'read' => [PageAuditRunMode::READ, 'page_audit.mode.read', false];
        yield 'simulation' => [PageAuditRunMode::SIMULATION, 'page_audit.mode.simulation', true];
    }
}
