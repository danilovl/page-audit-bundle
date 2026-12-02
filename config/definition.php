<?php declare(strict_types=1);

use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;

$stringList = static function (
    NodeBuilder $children,
    string $name,
    array $default = []
): void {
    $children->arrayNode($name)
        ->beforeNormalization()->castToArray()->end()
        ->scalarPrototype()->end()
        ->defaultValue($default)
    ->end();
};

$patternMap = static function (
    NodeBuilder $children,
    string $name,
    array $default
): void {
    $children->arrayNode($name)
        ->normalizeKeys(false)
        ->useAttributeAsKey('pattern')
        ->scalarPrototype()->end()
        ->defaultValue($default)
    ->end();
};

$serviceMap = static function (NodeBuilder $children, string $name): void {
    $children->arrayNode($name)
        ->normalizeKeys(false)
        ->useAttributeAsKey('name')
        ->beforeNormalization()
            ->always(static function (mixed $values): array {
                $normalized = [];
                foreach ((array) $values as $key => $value) {
                    $items = is_array($value) ? array_filter($value, is_scalar(...)) : [];
                    $strings = array_map(strval(...), $items);
                    $joined = implode(',', $strings);
                    $normalized[$key] = is_array($value) ? $joined : $value;
                }

                return $normalized;
            })
        ->end()
        ->scalarPrototype()->end()
    ->end();
};

return static function (DefinitionConfigurator $definition) use ($stringList, $patternMap, $serviceMap): void {
    $defaults = require __DIR__ . '/defaults.php';
    $values = $defaults['values'];

    $root = $definition->rootNode()->children();
    $root->scalarNode('base_url')->defaultNull()->end()
        ->scalarNode('role')->defaultValue('ROLE_ADMIN')->end()
        ->scalarNode('layout')->defaultValue('@PageAudit/layout.html.twig')->end()
        ->scalarNode('cache_pool')->defaultValue('cache.app')->end()
        ->scalarNode('transport')->defaultNull()->end()
        ->scalarNode('console_path')->defaultNull()->end()
        ->integerNode('max_pages')->defaultValue(800)->min(1)->end()
        ->integerNode('max_urls_per_route')->defaultValue(1)->min(1)->end()
        ->integerNode('batch_seconds')->defaultValue(20)->min(1)->end()
        ->integerNode('request_timeout')->defaultValue(60)->min(1)->end()
        ->integerNode('history_limit')->defaultValue(10)->min(1)->end()
        ->integerNode('ttl_days')->defaultValue(30)->min(1)->end()
        ->integerNode('refresh_seconds')->defaultValue(3)->min(1)->end()
        ->integerNode('stalled_seconds')->defaultValue(600)->min(60)->end()
        ->integerNode('concurrency')->defaultValue(1)->min(1)->max(64)->end()
        ->booleanNode('block_external_http')->defaultTrue()->end();
    $stringList($root, 'base_urls');
    $stringList($root, 'skip_routes');
    $root->arrayNode('sandbox_request_attributes')
        ->useAttributeAsKey('name')
        ->variablePrototype()->end()
    ->end();

    $isolation = $root->arrayNode('isolation')->addDefaultsIfNotSet()->children();
    $isolation->enumNode('mode')->values(['auto', 'manual'])->defaultValue('auto')->end();
    $serviceMap($isolation, 'services');
    $profile = $isolation->arrayNode('profiles')
        ->useAttributeAsKey('key')
        ->arrayPrototype()
        ->children();
    $profile->scalarNode('label')->defaultNull()->end();
    $profile->arrayNode('headers')
        ->normalizeKeys(false)
        ->useAttributeAsKey('name')
        ->scalarPrototype()->end()
    ->end();
    $serviceMap($profile, 'services');

    $simulation = $root->arrayNode('simulation')->addDefaultsIfNotSet()->children();
    $database = $simulation->arrayNode('databases')
        ->useAttributeAsKey('key')
        ->arrayPrototype()
        ->children();
    $database->scalarNode('name')->defaultNull()->end()
        ->scalarNode('url')->defaultNull()->end()
        ->booleanNode('copy')->defaultTrue()->end()
        ->scalarNode('sandbox')->defaultNull()->end()
        ->booleanNode('existing')->defaultFalse()->end()
        ->scalarNode('elasticsearch_prefix')->defaultValue('')->end();
    $simulation->scalarNode('database_pattern')->defaultNull()->end()
        ->scalarNode('sandbox_suffix')->defaultValue('_page_audit')->end()
        ->integerNode('guess_attempts')->defaultValue(5)->min(1)->end()
        ->integerNode('fix_attempts')->defaultValue(4)->min(0)->end();
    $stringList($simulation, 'openapi');
    $stringList($simulation, 'skip_routes');
    $stringList($simulation, 'delete_routes');

    $thresholds = $root->arrayNode('thresholds')->addDefaultsIfNotSet()->children();
    $thresholdDefaults = [
        'time_warning_ms' => 500,
        'time_critical_ms' => 1_500,
        'query_warning' => 30,
        'query_critical' => 100,
        'repeat_warning' => 5,
        'repeat_critical' => 20,
        'slow_query_ms' => 100,
        'query_time_warning_ms' => 200,
        'query_time_critical_ms' => 800,
        'memory_warning_mb' => 32,
        'memory_critical_mb' => 96,
        'size_warning_kb' => 500,
        'size_critical_kb' => 2_000,
        'element_warning' => 3_000,
        'element_critical' => 8_000
    ];
    foreach ($thresholdDefaults as $thresholdName => $thresholdValue) {
        $thresholds->integerNode($thresholdName)->defaultValue($thresholdValue)->end();
    }

    $heuristics = $root->arrayNode('heuristics')->addDefaultsIfNotSet()->children();
    $stringList($heuristics, 'skip_routes', $defaults['skip_routes']);
    $stringList($heuristics, 'delete_routes', $defaults['delete_routes']);
    $stringList($heuristics, 'api_path_prefixes', $defaults['api_path_prefixes']);
    $heuristics->arrayNode('parallel_options')
        ->integerPrototype()->end()
        ->defaultValue($defaults['parallel_options'])
    ->end();
    $stringList($heuristics, 'owner_associations', $defaults['owner_associations']);
    $stringList($heuristics, 'csrf_headers', $defaults['csrf_headers']);
    $stringList($heuristics, 'worker_transports', $defaults['worker_transports']);
    $heuristics->scalarNode('html_form_error_pattern')->defaultValue($defaults['html_form_error_pattern'])->end()
        ->scalarNode('html_form_error_message_pattern')->defaultValue($defaults['html_form_error_message_pattern'])->end()
        ->scalarNode('twig_encoder_pattern')->defaultValue($defaults['twig_encoder_pattern'])->end()
        ->scalarNode('aws_write_command_pattern')->defaultValue($defaults['aws_write_command_pattern'])->end()
        ->scalarNode('read_write_ignore_table_pattern')->defaultValue($defaults['read_write_ignore_table_pattern'])->end()
        ->scalarNode('worker_transport_exclude_pattern')->defaultValue($defaults['worker_transport_exclude_pattern'])->end();

    $user = $heuristics->arrayNode('user')->addDefaultsIfNotSet()->children();
    foreach (['identifier_fields', 'role_fields', 'enabled_fields', 'password_fields', 'service_roles'] as $userList) {
        $stringList($user, $userList, $defaults['user'][$userList]);
    }

    $user->scalarNode('role_pattern')->defaultValue($defaults['user']['role_pattern'])->end();

    $openApi = $heuristics->arrayNode('openapi')->addDefaultsIfNotSet()->children();
    $stringList($openApi, 'route_names', $defaults['openapi']['route_names']);
    $openApi->scalarNode('path_pattern')->defaultValue($defaults['openapi']['path_pattern'])->end();

    $ajax = $heuristics->arrayNode('ajax')->addDefaultsIfNotSet()->children();
    $ajax->scalarNode('route_name_pattern')->defaultValue($defaults['ajax']['route_name_pattern'])->end()
        ->scalarNode('path_pattern')->defaultValue($defaults['ajax']['path_pattern'])->end();

    $routeNames = $heuristics->arrayNode('route_names')->addDefaultsIfNotSet()->children();
    $stringList($routeNames, 'ignored_tokens', $defaults['route_names']['ignored_tokens']);
    $stringList($routeNames, 'action_tokens', $defaults['route_names']['action_tokens']);

    $retry = $heuristics->arrayNode('retry')->addDefaultsIfNotSet()->children();
    foreach (['query_statuses', 'record_statuses'] as $retryList) {
        $retry->arrayNode($retryList)
            ->integerPrototype()->end()
            ->defaultValue($defaults['retry'][$retryList])
        ->end();
    }

    $valueNode = $heuristics->arrayNode('values')->addDefaultsIfNotSet()->children();
    foreach (['dates', 'formats', 'numbers', 'texts'] as $mapName) {
        $patternMap($valueNode, $mapName, $values[$mapName]);
    }

    $stringList($valueNode, 'date_formats', $values['date_formats']);
    $valueScalars = [
        'locale_pattern',
        'search_pattern',
        'search_value',
        'current_password_pattern',
        'new_password_pattern',
        'new_password_suffix',
        'amount_pattern',
        'amount_value',
        'rate_pattern',
        'rate_value',
        'default_text'
    ];
    foreach ($valueScalars as $valueScalar) {
        $valueNode->scalarNode($valueScalar)->defaultValue($values[$valueScalar])->end();
    }
};
