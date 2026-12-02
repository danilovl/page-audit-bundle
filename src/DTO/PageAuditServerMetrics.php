<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditServerMetrics
{
    /**
     * @param list<PageAuditQuery> $queries
     * @param list<string> $formErrors
     * @param list<string> $externalCalls
     * @param list<string> $simulatedEffects
     */
    public function __construct(
        public ?string $route,
        public ?string $controller,
        public float $totalMs,
        public float $bootMs,
        public float $beforeControllerMs,
        public float $controllerMs,
        public int $memoryPeakBytes,
        public int $queryCount,
        public float $queryTimeMs,
        public array $queries,
        public array $formErrors = [],
        public array $externalCalls = [],
        public array $simulatedEffects = [],
        public ?PageAuditException $exception = null
    ) {}

    public function repeatedQueryCount(): int
    {
        $repeated = 0;
        foreach ($this->queries as $query) {
            $repeated += max($query->count - 1, 0);
        }

        return $repeated;
    }

    public function maxQueryRepeat(): int
    {
        $max = 0;
        foreach ($this->queries as $query) {
            $max = max($max, $query->count);
        }

        return $max;
    }

    public function slowestQueryMs(): float
    {
        $max = 0.0;
        foreach ($this->queries as $query) {
            $max = max($max, $query->maxMs);
        }

        return $max;
    }
}
