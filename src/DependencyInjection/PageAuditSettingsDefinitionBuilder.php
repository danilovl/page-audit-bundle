<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DependencyInjection;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabase,
    PageAuditHeuristics,
    PageAuditIsolationProfile,
    PageAuditIsolationSettings,
    PageAuditSettings,
    PageAuditSimulationSettings,
    PageAuditThresholds,
    PageAuditValueHeuristics
};
use Danilovl\PageAuditBundle\Helper\PageAuditDatabaseHelper;
use Symfony\Component\DependencyInjection\Definition;

class PageAuditSettingsDefinitionBuilder
{
    private const int BYTES_IN_KB = 1_024;

    private const int BYTES_IN_MB = 1_048_576;

    private const int SECONDS_IN_DAY = 86_400;

    /**
     * @param array<string, mixed> $config
     */
    public static function build(array $config): Definition
    {
        $heuristics = self::section($config, 'heuristics');
        $simulation = self::section($config, 'simulation');
        $skipRoutes = [...self::list($heuristics, 'skip_routes'), ...self::list($config, 'skip_routes')];
        $ttlDays = self::int($config, 'ttl_days');

        return new Definition(PageAuditSettings::class, [
            '$baseUrl' => $config['base_url'] ?? null,
            '$role' => $config['role'] ?? 'ROLE_ADMIN',
            '$transport' => $config['transport'] ?? null,
            '$maxPages' => $config['max_pages'] ?? 800,
            '$maxUrlsPerRoute' => $config['max_urls_per_route'] ?? 1,
            '$batchSeconds' => $config['batch_seconds'] ?? 20,
            '$requestTimeout' => $config['request_timeout'] ?? 60,
            '$historyLimit' => $config['history_limit'] ?? 10,
            '$ttlSeconds' => $ttlDays * self::SECONDS_IN_DAY,
            '$refreshSeconds' => $config['refresh_seconds'] ?? 3,
            '$stalledSeconds' => $config['stalled_seconds'] ?? 600,
            '$concurrency' => $config['concurrency'] ?? 1,
            '$isExternalHttpBlocked' => $config['block_external_http'] ?? true,
            '$skipRoutes' => $skipRoutes,
            '$sandboxRequestAttributes' => self::section($config, 'sandbox_request_attributes'),
            '$thresholds' => self::thresholds(self::section($config, 'thresholds')),
            '$simulation' => self::simulation($simulation, $heuristics),
            '$isolation' => self::isolation(self::section($config, 'isolation')),
            '$heuristics' => self::heuristics($heuristics),
            '$consolePath' => $config['console_path'] ?? null,
            '$baseUrls' => self::list($config, 'base_urls')
        ]);
    }

    /**
     * @param array<string, mixed> $simulation
     * @param array<string, mixed> $heuristics
     */
    private static function simulation(array $simulation, array $heuristics): Definition
    {
        $sandboxSuffix = $simulation['sandbox_suffix'] ?? '_page_audit';
        $sandboxSuffix = is_string($sandboxSuffix) ? $sandboxSuffix : '_page_audit';
        $databases = [];
        $rows = self::section($simulation, 'databases');
        foreach ($rows as $key => $row) {
            $row = is_array($row) ? $row : [];
            $name = is_string($row['name'] ?? null) && $row['name'] !== '' ? $row['name'] : (string) $key;
            $sandbox = is_string($row['sandbox'] ?? null) && $row['sandbox'] !== '' ? $row['sandbox'] : PageAuditDatabaseHelper::sandboxName($name, $sandboxSuffix);
            $databases[] = new Definition(PageAuditDatabase::class, [
                '$key' => (string) $key,
                '$name' => $name,
                '$url' => is_string($row['url'] ?? null) && $row['url'] !== '' ? $row['url'] : null,
                '$isCopySource' => $row['copy'] ?? true,
                '$sandboxName' => $sandbox,
                '$isExisting' => $row['existing'] ?? false,
                '$elasticsearchPrefix' => $row['elasticsearch_prefix'] ?? ''
            ]);
        }

        $databasePattern = $simulation['database_pattern'] ?? null;
        $deleteRoutes = [...self::list($heuristics, 'delete_routes'), ...self::list($simulation, 'delete_routes')];

        return new Definition(PageAuditSimulationSettings::class, [
            '$databases' => $databases,
            '$databasePattern' => is_string($databasePattern) && $databasePattern !== '' ? $databasePattern : null,
            '$openApiSources' => self::list($simulation, 'openapi'),
            '$guessAttempts' => $simulation['guess_attempts'] ?? 5,
            '$fixAttempts' => $simulation['fix_attempts'] ?? 4,
            '$skipRoutes' => self::list($simulation, 'skip_routes'),
            '$deleteRoutes' => $deleteRoutes,
            '$sandboxSuffix' => $sandboxSuffix
        ]);
    }

    /**
     * @param array<string, mixed> $isolation
     */
    private static function isolation(array $isolation): Definition
    {
        $profiles = [];
        $rows = self::section($isolation, 'profiles');
        foreach ($rows as $key => $row) {
            $row = is_array($row) ? $row : [];
            $label = is_string($row['label'] ?? null) && $row['label'] !== '' ? $row['label'] : (string) $key;
            $profiles[] = new Definition(PageAuditIsolationProfile::class, [
                '$key' => (string) $key,
                '$label' => $label,
                '$headers' => $row['headers'] ?? [],
                '$services' => $row['services'] ?? []
            ]);
        }

        return new Definition(PageAuditIsolationSettings::class, [
            '$mode' => $isolation['mode'] ?? PageAuditIsolationSettings::MODE_AUTO,
            '$services' => self::section($isolation, 'services'),
            '$profiles' => $profiles
        ]);
    }

    /**
     * @param array<string, mixed> $thresholds
     */
    private static function thresholds(array $thresholds): Definition
    {
        return new Definition(PageAuditThresholds::class, [
            '$timeWarningMs' => $thresholds['time_warning_ms'] ?? 500,
            '$timeCriticalMs' => $thresholds['time_critical_ms'] ?? 1_500,
            '$queryWarning' => $thresholds['query_warning'] ?? 30,
            '$queryCritical' => $thresholds['query_critical'] ?? 100,
            '$repeatWarning' => $thresholds['repeat_warning'] ?? 5,
            '$repeatCritical' => $thresholds['repeat_critical'] ?? 20,
            '$slowQueryMs' => $thresholds['slow_query_ms'] ?? 100,
            '$queryTimeWarningMs' => $thresholds['query_time_warning_ms'] ?? 200,
            '$queryTimeCriticalMs' => $thresholds['query_time_critical_ms'] ?? 800,
            '$memoryWarningBytes' => self::int($thresholds, 'memory_warning_mb') * self::BYTES_IN_MB,
            '$memoryCriticalBytes' => self::int($thresholds, 'memory_critical_mb') * self::BYTES_IN_MB,
            '$sizeWarningBytes' => self::int($thresholds, 'size_warning_kb') * self::BYTES_IN_KB,
            '$sizeCriticalBytes' => self::int($thresholds, 'size_critical_kb') * self::BYTES_IN_KB,
            '$elementWarning' => $thresholds['element_warning'] ?? 3_000,
            '$elementCritical' => $thresholds['element_critical'] ?? 8_000
        ]);
    }

    /**
     * @param array<string, mixed> $heuristics
     */
    private static function heuristics(array $heuristics): Definition
    {
        $user = self::section($heuristics, 'user');
        $openApi = self::section($heuristics, 'openapi');
        $ajax = self::section($heuristics, 'ajax');
        $routeNames = self::section($heuristics, 'route_names');
        $retry = self::section($heuristics, 'retry');
        $values = self::section($heuristics, 'values');

        $valueDefinition = new Definition(PageAuditValueHeuristics::class, [
            '$dates' => self::section($values, 'dates'),
            '$dateFormats' => self::list($values, 'date_formats'),
            '$formats' => self::section($values, 'formats'),
            '$numbers' => self::section($values, 'numbers'),
            '$texts' => self::section($values, 'texts'),
            '$localePattern' => $values['locale_pattern'] ?? '',
            '$searchPattern' => $values['search_pattern'] ?? '',
            '$searchValue' => $values['search_value'] ?? '',
            '$currentPasswordPattern' => $values['current_password_pattern'] ?? '',
            '$newPasswordPattern' => $values['new_password_pattern'] ?? '',
            '$newPasswordSuffix' => $values['new_password_suffix'] ?? '',
            '$amountPattern' => $values['amount_pattern'] ?? '',
            '$amountValue' => $values['amount_value'] ?? '',
            '$ratePattern' => $values['rate_pattern'] ?? '',
            '$rateValue' => $values['rate_value'] ?? '',
            '$defaultText' => $values['default_text'] ?? ''
        ]);

        return new Definition(PageAuditHeuristics::class, [
            '$apiPathPrefixes' => self::list($heuristics, 'api_path_prefixes'),
            '$parallelOptions' => $heuristics['parallel_options'] ?? [],
            '$ownerAssociations' => self::list($heuristics, 'owner_associations'),
            '$csrfHeaders' => self::list($heuristics, 'csrf_headers'),
            '$userIdentifierFields' => self::list($user, 'identifier_fields'),
            '$userRoleFields' => self::list($user, 'role_fields'),
            '$userEnabledFields' => self::list($user, 'enabled_fields'),
            '$userPasswordFields' => self::list($user, 'password_fields'),
            '$serviceRoles' => self::list($user, 'service_roles'),
            '$rolePattern' => $user['role_pattern'] ?? '',
            '$openApiRouteNames' => self::list($openApi, 'route_names'),
            '$openApiPathPattern' => $openApi['path_pattern'] ?? '',
            '$ajaxRouteNamePattern' => $ajax['route_name_pattern'] ?? '',
            '$ajaxPathPattern' => $ajax['path_pattern'] ?? '',
            '$routeIgnoredTokens' => self::list($routeNames, 'ignored_tokens'),
            '$routeActionTokens' => self::list($routeNames, 'action_tokens'),
            '$htmlFormErrorPattern' => $heuristics['html_form_error_pattern'] ?? '',
            '$htmlFormErrorMessagePattern' => $heuristics['html_form_error_message_pattern'] ?? '',
            '$twigEncoderPattern' => $heuristics['twig_encoder_pattern'] ?? '',
            '$awsWriteCommandPattern' => $heuristics['aws_write_command_pattern'] ?? '',
            '$readWriteIgnoreTablePattern' => $heuristics['read_write_ignore_table_pattern'] ?? '',
            '$workerTransports' => self::list($heuristics, 'worker_transports'),
            '$workerTransportExcludePattern' => $heuristics['worker_transport_exclude_pattern'] ?? '',
            '$queryRetryStatuses' => $retry['query_statuses'] ?? [],
            '$recordRetryStatuses' => $retry['record_statuses'] ?? [],
            '$values' => $valueDefinition
        ]);
    }

    /**
     * @param array<mixed> $config
     * @return array<string, mixed>
     */
    private static function section(array $config, string $key): array
    {
        $section = $config[$key] ?? [];
        if (!is_array($section)) {
            return [];
        }

        $result = [];
        foreach ($section as $name => $value) {
            $sectionKey = (string) $name;
            $result[$sectionKey] = $value;
        }

        return $result;
    }

    /**
     * @param array<mixed> $config
     * @return list<string>
     */
    private static function list(array $config, string $key): array
    {
        $items = $config[$key] ?? [];
        if (!is_array($items)) {
            return [];
        }

        $strings = array_filter($items, is_string(...));

        return array_values($strings);
    }

    /**
     * @param array<mixed> $config
     */
    private static function int(array $config, string $key): int
    {
        $value = $config[$key] ?? 0;

        return is_int($value) ? $value : 0;
    }
}
