<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\DependencyInjection;

use Danilovl\PageAuditBundle\DependencyInjection\PageAuditSettingsDefinitionBuilder;
use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Danilovl\PageAuditBundle\PageAuditBundle;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;

class PageAuditSettingsDefinitionBuilderTest extends KernelTestCase
{
    public function testScalarValuesAreMapped(): void
    {
        $config = [
            'base_url' => 'https://example.com',
            'role' => 'ROLE_AUDITOR',
            'transport' => 'audit',
            'max_pages' => 50,
            'ttl_days' => 2,
            'concurrency' => 4,
            'block_external_http' => false,
            'console_path' => 'bin/console'
        ];
        $settings = $this->buildSettings($config);

        $this->assertSame('https://example.com', $settings->baseUrl);
        $this->assertSame('ROLE_AUDITOR', $settings->role);
        $this->assertSame('audit', $settings->transport);
        $this->assertSame(50, $settings->maxPages);
        $this->assertSame(172_800, $settings->ttlSeconds);
        $this->assertSame(4, $settings->concurrency);
        $this->assertFalse($settings->isExternalHttpBlocked);
        $this->assertSame('bin/console', $settings->consolePath);
    }

    public function testThresholdUnitsAreConverted(): void
    {
        $config = [
            'thresholds' => [
                'memory_warning_mb' => 4,
                'size_critical_kb' => 3,
                'query_warning' => 7
            ]
        ];
        $settings = $this->buildSettings($config);
        $thresholds = $settings->thresholds;

        $this->assertSame(4_194_304, $thresholds->memoryWarningBytes);
        $this->assertSame(3_072, $thresholds->sizeCriticalBytes);
        $this->assertSame(7, $thresholds->queryWarning);
        $this->assertSame(100, $thresholds->queryCritical);
    }

    public function testSkipRoutesExtendDefaults(): void
    {
        $config = [
            'skip_routes' => ['~^admin_~'],
            'simulation' => [
                'skip_routes' => '~^export_~',
                'delete_routes' => ['~_wipe$~']
            ]
        ];
        $settings = $this->buildSettings($config);
        $skipRoutes = $settings->skipRoutes;
        $lastSkipRoute = end($skipRoutes);

        $this->assertContains('~^page_audit_~', $skipRoutes);
        $this->assertSame('~^admin_~', $lastSkipRoute);
        $this->assertSame(['~^export_~'], $settings->simulation->skipRoutes);
        $this->assertContains('~_wipe$~', $settings->simulation->deleteRoutes);
        $this->assertCount(2, $settings->simulation->deleteRoutes);
    }

    public function testHeuristicSkipRoutesCanBeReplaced(): void
    {
        $config = [
            'heuristics' => [
                'skip_routes' => ['~^only_~']
            ]
        ];
        $settings = $this->buildSettings($config);

        $this->assertSame(['~^only_~'], $settings->skipRoutes);
    }

    public function testDatabasesAreMapped(): void
    {
        $config = [
            'simulation' => [
                'database_pattern' => '~test~',
                'sandbox_suffix' => '_copy',
                'databases' => [
                    'main' => [],
                    'file' => [
                        'name' => '/data/app_test.db',
                        'url' => 'sqlite:////data/app_test.db'
                    ],
                    'fixed' => [
                        'name' => 'shop_test',
                        'sandbox' => 'shop_sandbox_test',
                        'copy' => false,
                        'existing' => true,
                        'elasticsearch_prefix' => 'es_'
                    ]
                ]
            ]
        ];
        $settings = $this->buildSettings($config);
        $simulation = $settings->simulation;
        [$main, $file, $fixed] = $simulation->databases;

        $this->assertSame('~test~', $simulation->databasePattern);
        $this->assertSame('main', $main->key);
        $this->assertSame('main', $main->name);
        $this->assertSame('main_copy', $main->sandboxName);
        $this->assertNull($main->url);
        $this->assertTrue($main->isCopySource);
        $this->assertFalse($main->isExisting);
        $this->assertSame('/data/app_test_copy.db', $file->sandboxName);
        $this->assertSame('sqlite:////data/app_test.db', $file->url);
        $this->assertSame('shop_sandbox_test', $fixed->sandboxName);
        $this->assertFalse($fixed->isCopySource);
        $this->assertTrue($fixed->isExisting);
        $this->assertSame('es_', $fixed->elasticsearchPrefix);
        $this->assertSame('copy:main', $main->getCopyReference());
        $this->assertSame('db:fixed', $fixed->getDatabaseReference());
    }

    public function testEmptyDatabasePatternIsNull(): void
    {
        $config = [
            'simulation' => [
                'database_pattern' => ''
            ]
        ];
        $settings = $this->buildSettings($config);

        $this->assertNull($settings->simulation->databasePattern);
    }

    public function testIsolationProfilesAreMapped(): void
    {
        $config = [
            'isolation' => [
                'mode' => 'manual',
                'services' => [
                    'http' => 'allow',
                    'http_allow_hosts' => ['a.example', 'b.example']
                ],
                'profiles' => [
                    'staging' => [
                        'headers' => ['X-Env' => 'staging'],
                        'services' => ['mailer' => 'drop']
                    ],
                    'named' => [
                        'label' => 'Named profile'
                    ]
                ]
            ]
        ];
        $settings = $this->buildSettings($config);
        $isolation = $settings->isolation;
        $staging = $isolation->findProfile('staging');
        $named = $isolation->findProfile('named');

        $this->assertSame('manual', $isolation->mode);
        $this->assertSame('a.example,b.example', $isolation->services['http_allow_hosts']);
        $this->assertSame('allow', $isolation->services['http']);
        $this->assertNotNull($staging);
        $this->assertSame('staging', $staging->label);
        $this->assertSame(['X-Env' => 'staging'], $staging->headers);
        $this->assertSame(['mailer' => 'drop'], $staging->services);
        $this->assertNotNull($named);
        $this->assertSame('Named profile', $named->label);
    }

    public function testValueMapsKeepPatterns(): void
    {
        $config = [
            'heuristics' => [
                'values' => [
                    'numbers' => ['~^size$~' => '5'],
                    'default_text' => 'Audit'
                ]
            ]
        ];
        $settings = $this->buildSettings($config);
        $values = $settings->heuristics->values;

        $this->assertSame(['~^size$~' => '5'], $values->numbers);
        $this->assertSame('Audit', $values->defaultText);
        $this->assertSame('a', $values->searchValue);
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('provideInvalidConfigIsRejectedCases')]
    public function testInvalidConfigIsRejected(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->buildSettings($config);
    }

    public static function provideInvalidConfigIsRejectedCases(): Generator
    {
        yield 'zero concurrency' => [
            ['concurrency' => 0]
        ];
        yield 'too high concurrency' => [
            ['concurrency' => 65]
        ];
        yield 'zero max pages' => [
            ['max_pages' => 0]
        ];
        yield 'short stalled time' => [
            ['stalled_seconds' => 59]
        ];
        yield 'unknown isolation mode' => [
            [
                'isolation' => ['mode' => 'random']
            ]
        ];
        yield 'negative fix attempts' => [
            [
                'simulation' => ['fix_attempts' => -1]
            ]
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function buildSettings(array $config): PageAuditSettings
    {
        $bundle = new PageAuditBundle;
        $extension = $bundle->getContainerExtension();
        if (!$extension instanceof ConfigurationExtensionInterface) {
            throw new RuntimeException('The bundle has no extension.');
        }

        $containerBuilder = new ContainerBuilder;
        $configuration = $extension->getConfiguration([], $containerBuilder);
        if ($configuration === null) {
            throw new RuntimeException('The bundle has no configuration.');
        }

        $processor = new Processor;
        $processedConfig = $processor->processConfiguration($configuration, [$config]);
        $definition = PageAuditSettingsDefinitionBuilder::build($processedConfig);
        $definition->setPublic(true);
        $containerBuilder->setDefinition(PageAuditSettings::class, $definition);
        $containerBuilder->compile();
        $settings = $containerBuilder->get(PageAuditSettings::class);
        if (!$settings instanceof PageAuditSettings) {
            throw new RuntimeException('Settings were not built.');
        }

        return $settings;
    }
}
