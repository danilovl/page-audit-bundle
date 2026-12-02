<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditSettings
{
    private const int TICK_SECONDS = 8;

    /**
     * @param list<string> $skipRoutes
     * @param list<string> $baseUrls
     * @param array<string, mixed> $sandboxRequestAttributes
     */
    public function __construct(
        public ?string $baseUrl,
        public string $role,
        public ?string $transport,
        public int $maxPages,
        public int $maxUrlsPerRoute,
        public int $batchSeconds,
        public int $requestTimeout,
        public int $historyLimit,
        public int $ttlSeconds,
        public int $refreshSeconds,
        public int $stalledSeconds,
        public int $concurrency,
        public bool $isExternalHttpBlocked,
        public array $skipRoutes,
        public array $sandboxRequestAttributes,
        public PageAuditThresholds $thresholds,
        public PageAuditSimulationSettings $simulation,
        public PageAuditIsolationSettings $isolation,
        public PageAuditHeuristics $heuristics,
        public ?string $consolePath = null,
        public array $baseUrls = []
    ) {}

    public function getRunSeconds(bool $isPageDriven): int
    {
        return $isPageDriven ? min($this->batchSeconds, self::TICK_SECONDS) : $this->batchSeconds;
    }

    public function getLeaseSeconds(bool $isPageDriven): int
    {
        return $this->getRunSeconds($isPageDriven) + $this->requestTimeout + 30;
    }

    public function getResumeAfterSeconds(bool $isPageDriven): int
    {
        return $this->getLeaseSeconds($isPageDriven) + $this->getRunSeconds($isPageDriven);
    }
}
