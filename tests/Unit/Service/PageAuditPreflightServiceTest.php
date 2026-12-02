<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditPreflight,
    PageAuditPreflightCheck,
    PageAuditSetupStep
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditCheckStatus,
    PageAuditRunDriver
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditIsolationService,
    PageAuditPreflightService,
    PageAuditProcessLauncher,
    PageAuditWorkerMonitor
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditCacheTrait,
    PageAuditSettingsTrait,
    PageAuditTemporaryDirectoryTrait
};
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use stdClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\ServiceLocator;

class PageAuditPreflightServiceTest extends TestCase
{
    use PageAuditCacheTrait;
    use PageAuditSettingsTrait;
    use PageAuditTemporaryDirectoryTrait;

    private ArrayAdapter $cachePool;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->cachePool = new ArrayAdapter;
        $this->projectDir = $this->createTemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
    }

    public function testLiveWorkerIsUsed(): void
    {
        $this->saveBeat('async', time());

        $preflight = $this->check(['async', 'failed']);

        $runCheck = $this->findCheck($preflight, 'run');
        $messengerCheck = $this->findCheck($preflight, 'messenger');
        $this->assertSame(PageAuditRunDriver::WORKER, $preflight->driver);
        $this->assertSame('async', $preflight->transport);
        $this->assertTrue($preflight->canStart());
        $this->assertSame(PageAuditCheckStatus::OK, $runCheck->status);
        $this->assertSame('page_audit.preflight.run.worker', $runCheck->messageKey);
        $this->assertSame(PageAuditCheckStatus::OK, $messengerCheck->status);
        $this->assertSame('page_audit.preflight.messenger.running', $messengerCheck->messageKey);
        $this->assertSame('page_audit.preflight.messenger.short_running', $messengerCheck->summaryKey);
        $this->assertSame([], $messengerCheck->setupSteps);
    }

    public function testProcessWithoutWorker(): void
    {
        $consolePath = $this->writeTemporaryFile('bin/console', '<?php');

        $preflight = $this->check(['async', 'failed']);

        $runCheck = $this->findCheck($preflight, 'run');
        $messengerCheck = $this->findCheck($preflight, 'messenger');
        $stepKeys = $this->stepKeys($messengerCheck);
        $this->assertSame(PageAuditRunDriver::PROCESS, $preflight->driver);
        $this->assertNull($preflight->transport);
        $this->assertSame(PageAuditCheckStatus::OK, $runCheck->status);
        $this->assertSame($consolePath, $runCheck->parameters['%console%']);
        $this->assertSame(PageAuditCheckStatus::INFO, $messengerCheck->status);
        $this->assertSame('page_audit.preflight.messenger.no_worker', $messengerCheck->messageKey);
        $this->assertSame('page_audit.preflight.messenger.short_not_used', $messengerCheck->summaryKey);
        $this->assertTrue($messengerCheck->isOptional);
        $expectedSteps = [
            'page_audit.preflight.setup.worker',
            'page_audit.preflight.setup.reload'
        ];
        $this->assertSame($expectedSteps, $stepKeys);
        $this->assertSame('php bin/console messenger:consume async', $messengerCheck->setupSteps[0]->snippet);
    }

    public function testPageDriverWithoutProcess(): void
    {
        $preflight = $this->check(['async']);

        $runCheck = $this->findCheck($preflight, 'run');
        $this->assertSame(PageAuditRunDriver::PAGE, $preflight->driver);
        $this->assertSame(PageAuditCheckStatus::WARNING, $runCheck->status);
        $this->assertSame('page_audit.preflight.run.page', $runCheck->messageKey);
        $this->assertTrue($preflight->canStart());
    }

    public function testStaleWorkerIsReported(): void
    {
        $this->saveBeat('async', time() - 300);

        $preflight = $this->check(['async']);

        $messengerCheck = $this->findCheck($preflight, 'messenger');
        $this->assertSame(PageAuditRunDriver::PAGE, $preflight->driver);
        $this->assertSame('page_audit.preflight.messenger.stale_worker', $messengerCheck->messageKey);
        $this->assertGreaterThanOrEqual(300, $messengerCheck->parameters['%seconds%']);
    }

    public function testUnknownConfiguredTransport(): void
    {
        $preflight = $this->check(['async'], 'audit');

        $messengerCheck = $this->findCheck($preflight, 'messenger');
        $stepKeys = $this->stepKeys($messengerCheck);
        $this->assertSame('page_audit.preflight.messenger.unknown_transport', $messengerCheck->messageKey);
        $this->assertSame('audit', $messengerCheck->parameters['%transport%']);
        $expectedSteps = [
            'page_audit.preflight.setup.messenger_config',
            'page_audit.preflight.setup.worker',
            'page_audit.preflight.setup.reload'
        ];
        $this->assertSame($expectedSteps, $stepKeys);
        $this->assertStringContainsString('audit:', (string) $messengerCheck->setupSteps[0]->snippet);
    }

    public function testConfiguredTransportIsLive(): void
    {
        $this->saveBeat('audit', time());

        $preflight = $this->check(['async', 'audit'], 'audit');

        $this->assertSame(PageAuditRunDriver::WORKER, $preflight->driver);
        $this->assertSame('audit', $preflight->transport);
    }

    public function testExcludedTransportsAreIgnored(): void
    {
        $this->saveBeat('failed', time());

        $preflight = $this->check(['failed', 'sync']);

        $messengerCheck = $this->findCheck($preflight, 'messenger');
        $this->assertSame(PageAuditRunDriver::PAGE, $preflight->driver);
        $this->assertSame('page_audit.preflight.messenger.no_transport', $messengerCheck->messageKey);
        $this->assertSame('async', $messengerCheck->parameters['%transport%']);
    }

    public function testAnyTransportWithoutPreference(): void
    {
        $this->saveBeat('jobs', time());

        $preflight = $this->check(
            transports: ['failed', 'jobs'],
            config: [
                'heuristics' => ['worker_transports' => []]
            ]
        );

        $this->assertSame(PageAuditRunDriver::WORKER, $preflight->driver);
        $this->assertSame('jobs', $preflight->transport);
    }

    public function testBrokenCacheBlocksStart(): void
    {
        $cachePool = $this->createFailingCache();

        $preflight = $this->check(
            transports: ['async'],
            cachePool: $cachePool
        );

        $cacheCheck = $this->findCheck($preflight, 'cache');
        $this->assertSame(PageAuditCheckStatus::ERROR, $cacheCheck->status);
        $this->assertSame('page_audit.preflight.cache_error', $cacheCheck->messageKey);
        $this->assertFalse($preflight->canStart());
    }

    /**
     * @param list<string> $transports
     * @param array<string, mixed> $config
     */
    private function check(
        array $transports,
        ?string $transport = null,
        array $config = [],
        ?CacheItemPoolInterface $cachePool = null
    ): PageAuditPreflight {
        $config['transport'] = $transport;
        $settings = $this->createSettings($config);
        $factories = [];
        foreach ($transports as $transportName) {
            $factories[$transportName] = static fn (): stdClass => new stdClass;
        }

        $locator = new ServiceLocator($factories);
        $monitor = new PageAuditWorkerMonitor($cachePool ?? $this->cachePool);
        $isolationService = new PageAuditIsolationService(
            settings: $settings,
            transports: $locator
        );
        $launcher = new PageAuditProcessLauncher($settings, $this->projectDir, 'test');
        $service = new PageAuditPreflightService(
            $settings,
            $monitor,
            $isolationService,
            $launcher
        );

        return $service->check();
    }

    private function findCheck(PageAuditPreflight $preflight, string $key): PageAuditPreflightCheck
    {
        foreach ($preflight->checks as $check) {
            if ($check->key === $key) {
                return $check;
            }
        }

        $this->fail('Check was not found.');
    }

    /**
     * @return list<string>
     */
    private function stepKeys(PageAuditPreflightCheck $check): array
    {
        return array_map(static fn (PageAuditSetupStep $step): string => $step->textKey, $check->setupSteps);
    }

    private function saveBeat(string $transport, int $time): void
    {
        $key = PageAuditConstant::CACHE_WORKER_PREFIX . $transport;
        $item = $this->cachePool->getItem($key);
        $item->set($time);
        $this->cachePool->save($item);
    }
}
