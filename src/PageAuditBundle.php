<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle;

use Danilovl\PageAuditBundle\Scenario\PageAuditScenarioInterface;
use Danilovl\PageAuditBundle\DependencyInjection\Compiler\PageAuditIsolationPass;
use Danilovl\PageAuditBundle\DependencyInjection\PageAuditSettingsDefinitionBuilder;
use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class PageAuditBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $isolationPass = new PageAuditIsolationPass;
        $container->addCompilerPass($isolationPass);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder
    ): void {
        $container->import('../config/services.php');
        $builder->registerForAutoconfiguration(PageAuditScenarioInterface::class)
            ->addTag(PageAuditScenarioInterface::TAG);

        $settingsDefinition = PageAuditSettingsDefinitionBuilder::build($config);
        $builder->setDefinition(PageAuditSettings::class, $settingsDefinition);

        $layout = is_string($config['layout'] ?? null) ? $config['layout'] : '@PageAudit/layout.html.twig';
        $builder->setParameter('page_audit.layout', $layout);

        $cachePool = is_string($config['cache_pool'] ?? null) ? $config['cache_pool'] : 'cache.app';
        $builder->setAlias('page_audit.cache', $cachePool);
    }
}
