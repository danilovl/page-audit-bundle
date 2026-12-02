<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\DependencyInjection;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIsolationSettings,
    PageAuditSettings
};
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class PageAuditSettingsDefaultsTest extends KernelTestCase
{
    private PageAuditSettings $settings;

    protected function setUp(): void
    {
        self::bootKernel();
        $settings = self::getContainer()->get(PageAuditSettings::class);
        if (!$settings instanceof PageAuditSettings) {
            throw new RuntimeException('Settings are not registered.');
        }

        $this->settings = $settings;
    }

    public function testScalarDefaults(): void
    {
        $this->assertNull($this->settings->baseUrl);
        $this->assertSame('ROLE_ADMIN', $this->settings->role);
        $this->assertNull($this->settings->transport);
        $this->assertSame(800, $this->settings->maxPages);
        $this->assertSame(1, $this->settings->maxUrlsPerRoute);
        $this->assertSame(20, $this->settings->batchSeconds);
        $this->assertSame(60, $this->settings->requestTimeout);
        $this->assertSame(10, $this->settings->historyLimit);
        $this->assertSame(2_592_000, $this->settings->ttlSeconds);
        $this->assertSame(3, $this->settings->refreshSeconds);
        $this->assertSame(600, $this->settings->stalledSeconds);
        $this->assertSame(1, $this->settings->concurrency);
        $this->assertTrue($this->settings->isExternalHttpBlocked);
        $this->assertNull($this->settings->consolePath);
    }

    public function testThresholdsAreConverted(): void
    {
        $thresholds = $this->settings->thresholds;

        $this->assertSame(500, $thresholds->timeWarningMs);
        $this->assertSame(1_500, $thresholds->timeCriticalMs);
        $this->assertSame(33_554_432, $thresholds->memoryWarningBytes);
        $this->assertSame(100_663_296, $thresholds->memoryCriticalBytes);
        $this->assertSame(512_000, $thresholds->sizeWarningBytes);
        $this->assertSame(2_048_000, $thresholds->sizeCriticalBytes);
        $this->assertSame(3_000, $thresholds->elementWarning);
    }

    public function testDefaultSkipRoutes(): void
    {
        $skipRoutes = $this->settings->skipRoutes;

        $this->assertContains('~^page_audit_~', $skipRoutes);
        $this->assertContains('~logout~', $skipRoutes);
        $this->assertContains('~^_~', $skipRoutes);
    }

    public function testSimulationDefaults(): void
    {
        $simulation = $this->settings->simulation;

        $this->assertSame([], $simulation->databases);
        $this->assertNull($simulation->databasePattern);
        $this->assertSame([], $simulation->openApiSources);
        $this->assertSame([], $simulation->skipRoutes);
        $this->assertSame(5, $simulation->guessAttempts);
        $this->assertSame(4, $simulation->fixAttempts);
        $this->assertSame('_page_audit', $simulation->sandboxSuffix);
        $this->assertSame(['~(^|_)(delete|remove|destroy|revoke|reset|clear|purge)(_|$)~'], $simulation->deleteRoutes);
        $this->assertTrue($simulation->isAllowedDatabase('anything'));
    }

    public function testHeuristicsDefaults(): void
    {
        $heuristics = $this->settings->heuristics;

        $this->assertSame(['/api/'], $heuristics->apiPathPrefixes);
        $this->assertSame([1, 2, 4, 8, 16], $heuristics->parallelOptions);
        $this->assertSame(['user', 'owner', 'createdBy', 'author'], $heuristics->ownerAssociations);
        $this->assertSame(['roles', 'role'], $heuristics->userRoleFields);
        $this->assertContains('ROLE_USER', $heuristics->serviceRoles);
        $this->assertSame([400, 422, 500], $heuristics->queryRetryStatuses);
        $this->assertSame([403, 404, 422], $heuristics->recordRetryStatuses);
        $this->assertSame(['async'], $heuristics->workerTransports);
        $this->assertTrue($heuristics->isApiPath('/api/products'));
        $this->assertFalse($heuristics->isApiPath('/products'));
    }

    public function testValueHeuristicsDefaults(): void
    {
        $values = $this->settings->heuristics->values;

        $this->assertSame('a', $values->searchValue);
        $this->assertSame('10', $values->amountValue);
        $this->assertSame('Page audit', $values->defaultText);
        $this->assertSame('1', $values->numbers['~^(page|p)$~i']);
        $this->assertSame('Y-m', $values->formats['~(^|_)month$|Month$~']);
    }

    public function testIsolationDefaults(): void
    {
        $isolation = $this->settings->isolation;

        $this->assertSame(PageAuditIsolationSettings::MODE_AUTO, $isolation->mode);
        $this->assertSame([], $isolation->services);
        $this->assertSame([], $isolation->profiles);
        $this->assertNull($isolation->findProfile('missing'));
    }

    public function testRunSecondsDependOnDriver(): void
    {
        $this->assertSame(8, $this->settings->getRunSeconds(true));
        $this->assertSame(20, $this->settings->getRunSeconds(false));
        $this->assertSame(98, $this->settings->getLeaseSeconds(true));
        $this->assertSame(106, $this->settings->getResumeAfterSeconds(true));
    }

    public function testLayoutAndCacheAreRegistered(): void
    {
        $container = self::getContainer();
        $layout = $container->getParameter('page_audit.layout');

        $this->assertSame('@PageAudit/layout.html.twig', $layout);
        $this->assertTrue($container->has('page_audit.cache'));
    }
}
