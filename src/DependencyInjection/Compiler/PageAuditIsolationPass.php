<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DependencyInjection\Compiler;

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
use Elastica\Client;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\{
    ContainerBuilder,
    Definition,
    Reference
};
use Symfony\Component\Mercure\{
    HubInterface,
    RemoteHubInterface
};

class PageAuditIsolationPass implements CompilerPassInterface
{
    private const string DOCTRINE_CONFIGURATION_PATTERN = '~^doctrine\.orm\.[A-Za-z0-9_]+_configuration$~';

    private const string AWS_CLIENT_INTERFACE = 'Aws\\AwsClientInterface';

    private const string ELASTICA_INDEX_TAG = 'fos_elastica.index';

    private const string MERCURE_HUB_TAG = 'mercure.hub';

    private const int DECORATION_PRIORITY = -1_024;

    public function process(ContainerBuilder $container): void
    {
        $integrations = [];
        $hasMessenger = $container->has('messenger.senders_locator');
        if ($hasMessenger) {
            $integrations[] = PageAuditIsolationService::INTEGRATION_MESSENGER;
        }

        $hasMailer = $container->has('mailer.transports');
        if ($hasMailer) {
            $integrations[] = PageAuditIsolationService::INTEGRATION_MAILER;
        }

        $hasMercure = interface_exists(HubInterface::class) && $container->findTaggedServiceIds(self::MERCURE_HUB_TAG) !== [];
        if ($hasMercure) {
            $integrations[] = PageAuditIsolationService::INTEGRATION_MERCURE;
        }

        $hasAws = $this->configureAws($container);
        if ($hasAws) {
            $integrations[] = PageAuditIsolationService::INTEGRATION_AWS;
        }

        $container->setParameter('page_audit.isolation', $integrations);
        $this->configureDoctrine($container);
        $this->configureMercure($container);
        $this->configureElasticsearch($container);
    }

    private function configureDoctrine(ContainerBuilder $container): void
    {
        $configurator = new Reference(PageAuditDoctrineConfigurator::class);
        $definitions = $container->getDefinitions();
        foreach ($definitions as $id => $definition) {
            $isConfiguration = preg_match(self::DOCTRINE_CONFIGURATION_PATTERN, $id) === 1;

            if ($isConfiguration && $definition->getConfigurator() === null) {
                $definition->setConfigurator([$configurator, 'configure']);
            }
        }
    }

    private function configureAws(ContainerBuilder $container): bool
    {
        $isAwsInstalled = interface_exists(self::AWS_CLIENT_INTERFACE);
        if (!$isAwsInstalled) {
            return false;
        }

        $hasClient = false;
        $configuratorDefinition = new Definition(PageAuditAwsConfigurator::class);
        $configuratorDefinition->setAutowired(true);
        $container->setDefinition(PageAuditAwsConfigurator::class, $configuratorDefinition);

        $configurator = new Reference(PageAuditAwsConfigurator::class);
        $definitions = $container->getDefinitions();
        foreach ($definitions as $definition) {
            $class = $this->resolveClass($container, $definition);
            $isAwsClient = $class !== null && is_subclass_of($class, self::AWS_CLIENT_INTERFACE);

            if ($isAwsClient && $definition->getConfigurator() === null) {
                $definition->setConfigurator([$configurator, 'configure']);
                $hasClient = true;
            }
        }

        return $hasClient;
    }

    private function configureMercure(ContainerBuilder $container): void
    {
        $isMercureInstalled = interface_exists(HubInterface::class);
        if (!$isMercureInstalled) {
            return;
        }

        $hubs = $container->findTaggedServiceIds(self::MERCURE_HUB_TAG);
        foreach ($hubs as $id => $tags) {
            $decoratorId = 'page_audit.mercure_hub.' . $id;
            $isRemoteHub = interface_exists(RemoteHubInterface::class);
            $decoratorClass = $isRemoteHub ? PageAuditMercureRemoteHub::class : PageAuditMercureHub::class;
            $decorator = new Definition($decoratorClass);
            $innerId = $decoratorId . '.inner';
            $innerReference = new Reference($innerId);
            $collectorReference = new Reference(PageAuditCollector::class);
            $decorator->setArguments([$innerReference, $collectorReference]);
            $decorator->setDecoratedService($id, null, self::DECORATION_PRIORITY);
            $container->setDefinition($decoratorId, $decorator);
        }
    }

    private function configureElasticsearch(ContainerBuilder $container): void
    {
        $isElasticaInstalled = class_exists(Client::class);
        $indexes = $container->findTaggedServiceIds(self::ELASTICA_INDEX_TAG);

        if (!$isElasticaInstalled || $indexes === []) {
            return;
        }

        $elasticsearchReference = new Reference(PageAuditElasticsearch::class);
        $clients = [];
        $names = [];
        foreach ($indexes as $id => $tags) {
            $definition = $container->getDefinition($id);
            $factory = $definition->getFactory();
            $arguments = $definition->getArguments();
            $name = $arguments['index_0'] ?? $arguments[0] ?? null;
            $clientReference = is_array($factory) ? $factory[0] : null;

            if (!$clientReference instanceof Reference || !is_string($name)) {
                continue;
            }

            $clients[] = $clientReference;
            $names[] = $name;
            $definition->setFactory([$elasticsearchReference, 'index']);
        }

        $elasticsearchDefinition = new Definition(PageAuditElasticsearch::class);
        $collectorReference = new Reference(PageAuditCollector::class);
        $elasticsearchDefinition->setArguments([$collectorReference, $clients, $names]);
        $container->setDefinition(PageAuditElasticsearch::class, $elasticsearchDefinition);
    }

    private function resolveClass(ContainerBuilder $container, Definition $definition): ?string
    {
        $class = $definition->getClass();
        if ($class === null) {
            return null;
        }

        $resolvedClass = $container->getParameterBag()->resolveValue($class);
        if (!is_string($resolvedClass)) {
            return null;
        }

        $reflectionClass = $container->getReflectionClass($resolvedClass, false);

        return $reflectionClass?->getName();
    }
}
