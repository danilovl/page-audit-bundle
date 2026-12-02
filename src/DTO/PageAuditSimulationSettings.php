<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditSimulationSettings
{
    /**
     * @param list<PageAuditDatabase> $databases
     * @param list<string> $openApiSources
     * @param list<string> $skipRoutes
     * @param list<string> $deleteRoutes
     */
    public function __construct(
        public array $databases,
        public ?string $databasePattern,
        public array $openApiSources,
        public int $guessAttempts,
        public int $fixAttempts,
        public array $skipRoutes,
        public array $deleteRoutes,
        public string $sandboxSuffix = '_page_audit'
    ) {}

    public function isAllowedDatabase(string $database): bool
    {
        if ($this->databasePattern === null) {
            return true;
        }

        return preg_match($this->databasePattern, $database) === 1;
    }
}
