<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditHeuristics
{
    /**
     * @param list<string> $apiPathPrefixes
     * @param list<int> $parallelOptions
     * @param list<string> $ownerAssociations
     * @param list<string> $csrfHeaders
     * @param list<string> $userIdentifierFields
     * @param list<string> $userRoleFields
     * @param list<string> $userEnabledFields
     * @param list<string> $userPasswordFields
     * @param list<string> $serviceRoles
     * @param list<string> $openApiRouteNames
     * @param list<string> $routeIgnoredTokens
     * @param list<string> $routeActionTokens
     * @param list<string> $workerTransports
     * @param list<int> $queryRetryStatuses
     * @param list<int> $recordRetryStatuses
     */
    public function __construct(
        public array $apiPathPrefixes,
        public array $parallelOptions,
        public array $ownerAssociations,
        public array $csrfHeaders,
        public array $userIdentifierFields,
        public array $userRoleFields,
        public array $userEnabledFields,
        public array $userPasswordFields,
        public array $serviceRoles,
        public string $rolePattern,
        public array $openApiRouteNames,
        public string $openApiPathPattern,
        public string $ajaxRouteNamePattern,
        public string $ajaxPathPattern,
        public array $routeIgnoredTokens,
        public array $routeActionTokens,
        public string $htmlFormErrorPattern,
        public string $htmlFormErrorMessagePattern,
        public string $twigEncoderPattern,
        public string $awsWriteCommandPattern,
        public string $readWriteIgnoreTablePattern,
        public array $workerTransports,
        public string $workerTransportExcludePattern,
        public array $queryRetryStatuses,
        public array $recordRetryStatuses,
        public PageAuditValueHeuristics $values
    ) {}

    public function isApiPath(string $path): bool
    {
        foreach ($this->apiPathPrefixes as $prefix) {
            $isApi = str_starts_with($path, $prefix);
            if ($isApi) {
                return true;
            }
        }

        return false;
    }
}
