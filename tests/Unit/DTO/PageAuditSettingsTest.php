<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditHeuristics,
    PageAuditIsolationSettings,
    PageAuditSettings,
    PageAuditSimulationSettings,
    PageAuditThresholds
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class PageAuditSettingsTest extends TestCase
{
    #[DataProvider('provideRunSecondsCases')]
    public function testRunSeconds(
        int $batchSeconds,
        bool $isPageDriven,
        int $expected
    ): void {
        $settings = $this->createSettings(batchSeconds: $batchSeconds, requestTimeout: 20);

        $this->assertSame($expected, $settings->getRunSeconds($isPageDriven));
    }

    public function testLeaseSecondsForWorker(): void
    {
        $settings = $this->createSettings(batchSeconds: 60, requestTimeout: 20);

        $this->assertSame(110, $settings->getLeaseSeconds(false));
        $this->assertSame(170, $settings->getResumeAfterSeconds(false));
    }

    public function testLeaseSecondsForPage(): void
    {
        $settings = $this->createSettings(batchSeconds: 60, requestTimeout: 20);

        $this->assertSame(58, $settings->getLeaseSeconds(true));
        $this->assertSame(66, $settings->getResumeAfterSeconds(true));
    }

    public static function provideRunSecondsCases(): Generator
    {
        yield 'worker uses batch' => [60, false, 60];
        yield 'page capped by tick' => [60, true, 8];
        yield 'page short batch' => [5, true, 5];
    }

    private function createSettings(int $batchSeconds, int $requestTimeout): PageAuditSettings
    {
        $thresholds = new ReflectionClass(PageAuditThresholds::class)->newInstanceWithoutConstructor();
        $simulation = new ReflectionClass(PageAuditSimulationSettings::class)->newInstanceWithoutConstructor();
        $heuristics = new ReflectionClass(PageAuditHeuristics::class)->newInstanceWithoutConstructor();

        return new PageAuditSettings(
            baseUrl: null,
            role: 'ROLE_ADMIN',
            transport: null,
            maxPages: 100,
            maxUrlsPerRoute: 3,
            batchSeconds: $batchSeconds,
            requestTimeout: $requestTimeout,
            historyLimit: 10,
            ttlSeconds: 3_600,
            refreshSeconds: 2,
            stalledSeconds: 120,
            concurrency: 1,
            isExternalHttpBlocked: true,
            skipRoutes: [],
            sandboxRequestAttributes: [],
            thresholds: $thresholds,
            simulation: $simulation,
            isolation: new PageAuditIsolationSettings,
            heuristics: $heuristics
        );
    }
}
