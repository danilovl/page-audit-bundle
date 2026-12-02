<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\DependencyInjection;

use Aws\S3\S3Client;
use Danilovl\PageAuditBundle\DependencyInjection\Compiler\PageAuditIsolationPass;
use Danilovl\PageAuditBundle\Isolation\Integration\{
    PageAuditAwsConfigurator,
    PageAuditElasticsearch,
    PageAuditMercureHub,
    PageAuditMercureRemoteHub
};
use Danilovl\PageAuditBundle\Isolation\PageAuditDoctrineConfigurator;
use Danilovl\PageAuditBundle\Service\{
    PageAuditCollector,
    PageAuditIsolationService
};
use Doctrine\ORM\Configuration;
use Elastica\{
    Client,
    Index
};
use stdClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\{
    ContainerBuilder,
    Definition,
    Reference
};
use Symfony\Component\Mercure\Hub;

class PageAuditIsolationPassTest extends KernelTestCase
{
    public function testNoIntegrationsWithoutServices(): void
    {
        $container = new ContainerBuilder;
        $this->process($container);
        $integrations = $container->getParameter('page_audit.isolation');

        $this->assertSame([], $integrations);
        $this->assertFalse($container->hasDefinition(PageAuditElasticsearch::class));
    }

    public function testMessengerAndMailerAreDetected(): void
    {
        $container = new ContainerBuilder;
        $container->register('messenger.senders_locator', stdClass::class);
        $container->register('mailer.transports', stdClass::class);
        $this->process($container);
        $integrations = $container->getParameter('page_audit.isolation');

        $expected = [
            PageAuditIsolationService::INTEGRATION_MESSENGER,
            PageAuditIsolationService::INTEGRATION_MAILER
        ];
        $this->assertSame($expected, $integrations);
    }

    public function testDoctrineConfiguratorIsAdded(): void
    {
        $container = new ContainerBuilder;
        $container->register('doctrine.orm.default_configuration', Configuration::class);
        $container->register('doctrine.orm.reports_configuration', Configuration::class);
        $customDefinition = $container->register('doctrine.orm.custom_configuration', Configuration::class);
        $customDefinition->setConfigurator('custom_configurator');
        $container->register('doctrine.orm.default_entity_manager', stdClass::class);
        $this->process($container);

        $defaultDefinition = $container->getDefinition('doctrine.orm.default_configuration');
        $reportsDefinition = $container->getDefinition('doctrine.orm.reports_configuration');
        $entityManagerDefinition = $container->getDefinition('doctrine.orm.default_entity_manager');
        $this->assertDoctrineConfigurator($defaultDefinition);
        $this->assertDoctrineConfigurator($reportsDefinition);
        $this->assertSame('custom_configurator', $customDefinition->getConfigurator());
        $this->assertNull($entityManagerDefinition->getConfigurator());
    }

    public function testAwsClientGetsConfigurator(): void
    {
        $container = new ContainerBuilder;
        $container->register('app.s3_client', S3Client::class);
        $container->register('app.other', stdClass::class);
        $this->process($container);

        $integrations = $container->getParameter('page_audit.isolation');
        $clientDefinition = $container->getDefinition('app.s3_client');
        $otherDefinition = $container->getDefinition('app.other');
        $configurator = $clientDefinition->getConfigurator();
        $this->assertIsArray($configurator);
        $this->assertInstanceOf(Reference::class, $configurator[0]);
        $this->assertSame(PageAuditAwsConfigurator::class, (string) $configurator[0]);
        $this->assertSame('configure', $configurator[1]);
        $this->assertNull($otherDefinition->getConfigurator());
        $this->assertTrue($container->hasDefinition(PageAuditAwsConfigurator::class));
        $this->assertSame([PageAuditIsolationService::INTEGRATION_AWS], $integrations);
    }

    public function testMercureHubIsDecorated(): void
    {
        $container = new ContainerBuilder;
        $hubDefinition = $container->register('mercure.hub.default', Hub::class);
        $hubDefinition->addTag('mercure.hub');
        $this->process($container);

        $integrations = $container->getParameter('page_audit.isolation');
        $decorator = $container->getDefinition('page_audit.mercure_hub.mercure.hub.default');
        $decoratedService = $decorator->getDecoratedService();
        $arguments = $decorator->getArguments();
        $decoratorClasses = [
            PageAuditMercureHub::class,
            PageAuditMercureRemoteHub::class
        ];
        $this->assertSame([PageAuditIsolationService::INTEGRATION_MERCURE], $integrations);
        $this->assertContains($decorator->getClass(), $decoratorClasses);
        $this->assertNotNull($decoratedService);
        $this->assertSame('mercure.hub.default', $decoratedService[0]);
        $this->assertSame(-1_024, $decoratedService[2]);
        $this->assertSame('page_audit.mercure_hub.mercure.hub.default.inner', (string) $arguments[0]);
        $this->assertSame(PageAuditCollector::class, (string) $arguments[1]);
    }

    public function testElasticaIndexesUseAuditFactory(): void
    {
        $container = new ContainerBuilder;
        $clientReference = new Reference('fos_elastica.client.default');
        $indexDefinition = $container->register('fos_elastica.index.products', Index::class);
        $indexDefinition->setFactory([$clientReference, 'getIndex']);
        $indexDefinition->setArguments(['products']);
        $indexDefinition->addTag('fos_elastica.index');
        $brokenDefinition = $container->register('fos_elastica.index.broken', Index::class);
        $brokenDefinition->setArguments(['broken']);
        $brokenDefinition->addTag('fos_elastica.index');
        $container->register('fos_elastica.client.default', Client::class);
        $this->process($container);

        $factory = $indexDefinition->getFactory();
        $elasticsearchDefinition = $container->getDefinition(PageAuditElasticsearch::class);
        $arguments = $elasticsearchDefinition->getArguments();
        $this->assertIsArray($factory);
        $this->assertSame(PageAuditElasticsearch::class, (string) $factory[0]);
        $this->assertSame('index', $factory[1]);
        $this->assertNull($brokenDefinition->getFactory());
        $this->assertSame(PageAuditCollector::class, (string) $arguments[0]);
        $this->assertEquals([$clientReference], $arguments[1]);
        $this->assertSame(['products'], $arguments[2]);
    }

    public function testKernelHasOnlyInstalledIntegrations(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $integrations = $container->getParameter('page_audit.isolation');

        $expected = [
            PageAuditIsolationService::INTEGRATION_MESSENGER,
            PageAuditIsolationService::INTEGRATION_MAILER
        ];
        $this->assertSame($expected, $integrations);
        $this->assertFalse($container->has(PageAuditElasticsearch::class));
        $this->assertFalse($container->has(PageAuditAwsConfigurator::class));
    }

    private function process(ContainerBuilder $container): void
    {
        $pass = new PageAuditIsolationPass;
        $pass->process($container);
    }

    private function assertDoctrineConfigurator(Definition $definition): void
    {
        $configurator = $definition->getConfigurator();

        $this->assertIsArray($configurator);
        $this->assertInstanceOf(Reference::class, $configurator[0]);
        $this->assertSame(PageAuditDoctrineConfigurator::class, (string) $configurator[0]);
        $this->assertSame('configure', $configurator[1]);
    }
}
