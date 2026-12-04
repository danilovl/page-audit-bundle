<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditConnectionParams,
    PageAuditDatabaseTarget,
    PageAuditIsolationChoice,
    PageAuditIsolationComponent,
    PageAuditIsolationGroup,
    PageAuditIsolationModes,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditIsolationKey,
    PageAuditRunStatus
};
use Danilovl\PageAuditBundle\Isolation\Integration\PageAuditElasticsearch;
use Danilovl\PageAuditBundle\Service\PageAuditIsolationService;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditSettingsTrait;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ServiceLocator;

class PageAuditIsolationServiceTest extends TestCase
{
    use PageAuditSettingsTrait;

    public function testDefaultComponents(): void
    {
        $settings = $this->createSettings();
        $service = new PageAuditIsolationService($settings);

        $components = $service->components();

        $keys = array_map(static fn (PageAuditIsolationComponent $component): string => $component->key, $components);
        $this->assertSame(['database', 'doctrine_cache', 'http'], $keys);
        $this->assertSame(PageAuditIsolationComponent::MODE_BLOCKED, $components[2]->mode);
        $this->assertSame(PageAuditIsolationKey::MODE_BLOCK, $components[2]->selectedMode);
    }

    public function testIntegrationComponents(): void
    {
        $config = [
            'block_external_http' => false,
            'sandbox_request_attributes' => ['_audit' => true]
        ];
        $settings = $this->createSettings($config);
        $integrations = [
            PageAuditIsolationService::INTEGRATION_MESSENGER,
            PageAuditIsolationService::INTEGRATION_MAILER,
            PageAuditIsolationService::INTEGRATION_MERCURE,
            PageAuditIsolationService::INTEGRATION_AWS
        ];
        $service = new PageAuditIsolationService($settings, $integrations);

        $components = $service->components();

        $keys = array_map(static fn (PageAuditIsolationComponent $component): string => $component->key, $components);
        $expectedKeys = [
            'database',
            'doctrine_cache',
            'messenger',
            'mailer',
            'mercure',
            'aws',
            'http',
            'attributes'
        ];
        $this->assertSame($expectedKeys, $keys);
        $this->assertSame(PageAuditIsolationComponent::MODE_SANDBOX, $components[6]->mode);
        $this->assertSame('_audit', $components[7]->detail);
    }

    public function testComponentUsesConfiguredMode(): void
    {
        $config = [
            'isolation' => [
                'services' => [
                    'doctrine_cache' => 'dsn',
                    'doctrine_cache_dsn' => 'redis://localhost'
                ]
            ]
        ];
        $settings = $this->createSettings($config);
        $service = new PageAuditIsolationService($settings);

        $components = $service->components();

        $cacheComponent = $components[1];
        $this->assertSame('dsn', $cacheComponent->selectedMode);
        $this->assertSame(['doctrine_cache_dsn' => 'redis://localhost'], $cacheComponent->extraValues);
        $this->assertTrue($cacheComponent->isConfigurable());
    }

    public function testComponentIgnoresInvalidMode(): void
    {
        $config = [
            'isolation' => [
                'services' => ['doctrine_cache' => 'unknown']
            ]
        ];
        $settings = $this->createSettings($config);
        $service = new PageAuditIsolationService($settings);

        $components = $service->components();

        $this->assertSame(PageAuditIsolationKey::MODE_MEMORY, $components[1]->selectedMode);
    }

    public function testGroupsByComponentMode(): void
    {
        $settings = $this->createSettings();
        $integrations = [PageAuditIsolationService::INTEGRATION_MAILER];
        $service = new PageAuditIsolationService($settings, $integrations);

        $groups = $service->groups();

        $groupKeys = array_map(static fn (PageAuditIsolationGroup $group): string => $group->key, $groups);
        $this->assertSame(['copied', 'isolated', 'outside'], $groupKeys);
        $this->assertCount(1, $groups[0]->components);
        $this->assertCount(1, $groups[1]->components);
        $this->assertCount(2, $groups[2]->components);
    }

    public function testTransportNamesAreSorted(): void
    {
        $settings = $this->createSettings();
        $transportFactories = [
            'sync' => static fn (): stdClass => new stdClass,
            'async' => static fn (): stdClass => new stdClass,
            'failed' => static fn (): stdClass => new stdClass
        ];
        $transports = new ServiceLocator($transportFactories);
        $service = new PageAuditIsolationService(
            settings: $settings,
            transports: $transports
        );

        $names = $service->transportNames();

        $this->assertSame(['async', 'failed', 'sync'], $names);
    }

    public function testTransportNamesWithoutLocator(): void
    {
        $settings = $this->createSettings();
        $service = new PageAuditIsolationService($settings);

        $names = $service->transportNames();

        $this->assertSame([], $names);
    }

    public function testResolveAutoModes(): void
    {
        $settings = $this->createSettings();
        $service = new PageAuditIsolationService($settings);
        $choice = new PageAuditIsolationChoice;

        $modes = $service->resolve($choice);

        $this->assertSame(PageAuditIsolationKey::MODE_SANDBOX, $modes->get('messenger'));
        $this->assertSame(PageAuditIsolationKey::MODE_BLOCK, $modes->get('http'));
        $this->assertSame(PageAuditIsolationKey::MODE_MEMORY, $modes->get('doctrine_cache'));
    }

    public function testResolveAllowsHttpWhenNotBlocked(): void
    {
        $config = [
            'block_external_http' => false,
            'isolation' => [
                'services' => ['http_allow_hosts' => 'mercure']
            ]
        ];
        $settings = $this->createSettings($config);
        $service = new PageAuditIsolationService($settings);
        $choice = new PageAuditIsolationChoice;

        $modes = $service->resolve($choice);

        $this->assertSame(PageAuditIsolationKey::MODE_ALLOW, $modes->get('http'));
        $this->assertSame('mercure', $modes->get('http_allow_hosts'));
    }

    public function testAutoModeIgnoresConfiguredServices(): void
    {
        $config = [
            'isolation' => [
                'services' => ['messenger' => 'drop']
            ]
        ];
        $settings = $this->createSettings($config);
        $service = new PageAuditIsolationService($settings);
        $overrides = new PageAuditIsolationModes(['messenger' => 'real']);
        $choice = new PageAuditIsolationChoice(overrides: $overrides);

        $modes = $service->resolve($choice);

        $this->assertSame(PageAuditIsolationKey::MODE_SANDBOX, $modes->get('messenger'));
    }

    public function testManualModeMergesValidModes(): void
    {
        $config = [
            'isolation' => [
                'mode' => 'manual',
                'services' => [
                    'messenger' => 'drop',
                    'mailer' => 'invalid',
                    'mailer_dsn' => 'smtp://mailpit'
                ]
            ]
        ];
        $settings = $this->createSettings($config);
        $service = new PageAuditIsolationService($settings);
        $overridesData = [
            'http' => 'allow',
            'aws' => 'nonsense',
            'unknown' => 'value'
        ];
        $overrides = new PageAuditIsolationModes($overridesData);
        $choice = new PageAuditIsolationChoice(overrides: $overrides);

        $modes = $service->resolve($choice);

        $this->assertSame(PageAuditIsolationKey::MODE_DROP, $modes->get('messenger'));
        $this->assertSame(PageAuditIsolationKey::MODE_RECORD, $modes->get('mailer'));
        $this->assertSame('smtp://mailpit', $modes->get('mailer_dsn'));
        $this->assertSame(PageAuditIsolationKey::MODE_ALLOW, $modes->get('http'));
        $this->assertSame(PageAuditIsolationKey::MODE_SIMULATE_WRITES, $modes->get('aws'));
        $this->assertNull($modes->get('unknown'));
    }

    public function testProfileModesApplyInAutoMode(): void
    {
        $config = [
            'isolation' => [
                'profiles' => [
                    'staging' => [
                        'label' => 'Staging',
                        'services' => ['messenger' => 'real']
                    ]
                ]
            ]
        ];
        $settings = $this->createSettings($config);
        $service = new PageAuditIsolationService($settings);
        $choice = new PageAuditIsolationChoice(profile: 'staging');

        $modes = $service->resolve($choice);

        $this->assertSame(PageAuditIsolationKey::MODE_REAL, $modes->get('messenger'));
    }

    public function testElasticsearchComponent(): void
    {
        $settings = $this->createSettings();
        $elasticsearch = $this->createStub(PageAuditElasticsearch::class);
        $elasticsearch->method('names')->willReturn(['products', 'orders']);
        $service = new PageAuditIsolationService(
            settings: $settings,
            elasticsearch: $elasticsearch
        );

        $components = $service->components();

        $elasticsearchComponent = $components[2];
        $this->assertSame('elasticsearch', $elasticsearchComponent->key);
        $this->assertSame(PageAuditIsolationComponent::MODE_COPY, $elasticsearchComponent->mode);
        $this->assertSame('products, orders', $elasticsearchComponent->detail);
    }

    public function testPrepareCopiesElasticsearch(): void
    {
        $settings = $this->createSettings();
        $elasticsearch = $this->createStub(PageAuditElasticsearch::class);
        $elasticsearch->method('copy')->willReturn(12);
        $elasticsearch->method('names')->willReturn(['products']);
        $elasticsearch->method('sourceName')->willReturn('test_products');
        $service = new PageAuditIsolationService(
            settings: $settings,
            elasticsearch: $elasticsearch
        );
        $run = $this->createRun();
        $target = $this->createTarget();

        $service->prepare($run, $target);

        $this->assertSame(['Elasticsearch: test_products → *_page_audit, 12 documents'], $run->isolationNotes);
    }

    public function testPrepareSkipsSharedElasticsearch(): void
    {
        $settings = $this->createSettings();
        $elasticsearch = $this->createMock(PageAuditElasticsearch::class);
        $elasticsearch->expects($this->never())->method('copy');
        $service = new PageAuditIsolationService(
            settings: $settings,
            elasticsearch: $elasticsearch
        );
        $run = $this->createRun();
        $run->isolation = new PageAuditIsolationModes(['elasticsearch' => 'shared']);
        $target = $this->createTarget();

        $service->prepare($run, $target);

        $this->assertSame([], $run->isolationNotes);
    }

    public function testCheckWithoutElasticsearch(): void
    {
        $settings = $this->createSettings();
        $service = new PageAuditIsolationService($settings);

        $result = $service->check('prefix_');

        $this->assertNull($result);
    }

    public function testCheckReportsMissingIndexes(): void
    {
        $settings = $this->createSettings();
        $elasticsearch = $this->createStub(PageAuditElasticsearch::class);
        $elasticsearch->method('missingSources')->willReturn(['products', 'orders']);
        $service = new PageAuditIsolationService(
            settings: $settings,
            elasticsearch: $elasticsearch
        );

        $result = $service->check('prefix_');

        $this->assertSame('Elasticsearch index not found: products, orders', $result);
    }

    private function createRun(): PageAuditRun
    {
        $createdAt = new DateTimeImmutable;

        return new PageAuditRun(
            id: 'run-1',
            status: PageAuditRunStatus::RUNNING,
            username: 'admin',
            baseUrl: 'http://localhost',
            environment: 'test',
            maxPages: 100,
            createdAt: $createdAt
        );
    }

    private function createTarget(): PageAuditDatabaseTarget
    {
        $params = new PageAuditConnectionParams(['driver' => 'pdo_sqlite']);

        return new PageAuditDatabaseTarget(
            reference: 'db:app',
            name: 'app_page_audit',
            params: $params,
            isCopy: true,
            sourceName: 'app',
            sourceParams: $params,
            elasticsearchPrefix: 'test_'
        );
    }
}
