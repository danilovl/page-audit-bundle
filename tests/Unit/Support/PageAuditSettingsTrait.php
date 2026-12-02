<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

use Danilovl\PageAuditBundle\DependencyInjection\PageAuditSettingsDefinitionBuilder;
use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use LogicException;
use Symfony\Component\DependencyInjection\Definition;

trait PageAuditSettingsTrait
{
    private const array THRESHOLD_DEFAULTS = [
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

    /**
     * @param array<string, mixed> $config
     */
    private function createSettings(array $config = []): PageAuditSettings
    {
        $defaultsPath = dirname(__DIR__, 3) . '/config/defaults.php';
        $heuristics = require $defaultsPath;
        $heuristics = is_array($heuristics) ? $heuristics : [];

        $defaultConfig = [
            'ttl_days' => 30,
            'thresholds' => self::THRESHOLD_DEFAULTS,
            'heuristics' => $heuristics
        ];
        $mergedConfig = $this->mergeConfig($defaultConfig, $config);

        $definition = PageAuditSettingsDefinitionBuilder::build($mergedConfig);
        $settings = $this->instantiateDefinition($definition);

        if (!$settings instanceof PageAuditSettings) {
            throw new LogicException('Settings were not created.');
        }

        return $settings;
    }

    /**
     * @param array<mixed> $base
     * @param array<mixed> $override
     * @return array<mixed>
     */
    private function mergeConfig(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            $baseValue = $base[$key] ?? null;
            $isMap = is_array($value) && is_array($baseValue) && !array_is_list($value) && !array_is_list($baseValue);
            $base[$key] = $isMap ? $this->mergeConfig($baseValue, $value) : $value;
        }

        return $base;
    }

    private function instantiateDefinition(Definition $definition): object
    {
        $class = $definition->getClass();

        if ($class === null || !class_exists($class)) {
            throw new LogicException('Definition has no class.');
        }

        $arguments = [];
        $definitionArguments = $definition->getArguments();
        foreach ($definitionArguments as $name => $argument) {
            $argumentName = mb_ltrim((string) $name, '$');
            $arguments[$argumentName] = $this->resolveArgument($argument);
        }

        return new $class(...$arguments);
    }

    private function resolveArgument(mixed $argument): mixed
    {
        if ($argument instanceof Definition) {
            return $this->instantiateDefinition($argument);
        }

        if (!is_array($argument)) {
            return $argument;
        }

        $resolved = [];
        foreach ($argument as $key => $value) {
            $resolved[$key] = $this->resolveArgument($value);
        }

        return $resolved;
    }
}
