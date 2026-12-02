<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditConnectionParams,
    PageAuditException,
    PageAuditIsolationModes,
    PageAuditQuery,
    PageAuditQueryStat,
    PageAuditServerMetrics
};
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Helper\PageAuditSqlHelper;

class PageAuditCollector
{
    private const int QUERY_LIMIT = 100;

    private ?string $requestId = null;

    private ?PageAuditConnectionParams $sandboxParams = null;

    private ?string $username = null;

    private float $requestStartedAt = 0.0;

    private float $kernelStartedAt = 0.0;

    private ?float $controllerStartedAt = null;

    private int $queryCount = 0;

    private float $queryTimeMs = 0.0;

    /**
     * @var array<string, PageAuditQueryStat>
     */
    private array $queries = [];

    /**
     * @var list<string>
     */
    private array $formErrors = [];

    /**
     * @var list<string>
     */
    private array $externalCalls = [];

    /**
     * @var list<string>
     */
    private array $simulatedEffects = [];

    private ?PageAuditException $exception = null;

    private bool $isFinished = false;

    private PageAuditIsolationModes $isolation;

    public function __construct()
    {
        $this->isolation = new PageAuditIsolationModes;
    }

    public function isActive(): bool
    {
        return $this->requestId !== null;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    public function getSandboxParams(): ?PageAuditConnectionParams
    {
        return $this->sandboxParams;
    }

    public function isSandbox(): bool
    {
        return $this->sandboxParams !== null;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function mode(PageAuditIsolationKey $key): string
    {
        return $this->isolation->mode($key);
    }

    public function isolationOption(string $option): string
    {
        return $this->isolation->option($option);
    }

    /**
     */
    public function start(
        string $requestId,
        float $requestStartedAt,
        ?PageAuditConnectionParams $sandboxParams,
        ?string $username,
        PageAuditIsolationModes $isolation = new PageAuditIsolationModes
    ): void {
        $this->requestId = $requestId;
        $this->isolation = $isolation;
        $this->isFinished = false;
        $this->sandboxParams = $sandboxParams;
        $this->username = $username;
        $this->requestStartedAt = $requestStartedAt;
        $this->kernelStartedAt = microtime(true);
        $this->controllerStartedAt = null;
        $this->queryCount = 0;
        $this->queryTimeMs = 0.0;
        $this->queries = [];
        $this->formErrors = [];
        $this->externalCalls = [];
        $this->simulatedEffects = [];
        $this->exception = null;
    }

    public function setException(PageAuditException $exception): void
    {
        if ($this->isActive()) {
            $this->exception = $exception;
        }
    }

    public function addExternalCall(string $method, string $url): void
    {
        if ($this->isActive()) {
            $this->externalCalls[] = $method . ' ' . $url;
        }
    }

    public function addSimulatedEffect(string $kind, string $detail): void
    {
        if ($this->isActive()) {
            $this->simulatedEffects[] = $kind . ': ' . $detail;
        }
    }

    public function addFormError(string $message): void
    {
        if ($this->isActive()) {
            $this->formErrors[] = $message;
        }
    }

    public function markController(): void
    {
        if ($this->isActive() && $this->controllerStartedAt === null) {
            $this->controllerStartedAt = microtime(true);
        }
    }

    public function addQuery(string $sql, float $durationMs): void
    {
        if (!$this->isActive()) {
            return;
        }

        $this->queryCount++;
        $this->queryTimeMs += $durationMs;

        $normalized = PageAuditSqlHelper::normalize($sql);
        $stat = $this->queries[$normalized] ?? new PageAuditQueryStat;
        $stat->add($durationMs);
        $this->queries[$normalized] = $stat;
    }

    public function finish(?string $route, ?string $controller): PageAuditServerMetrics
    {
        $now = microtime(true);
        $controllerStartedAt = $this->controllerStartedAt ?? $now;

        $queries = [];
        foreach ($this->queries as $sql => $stat) {
            $queries[] = new PageAuditQuery(
                sql: $sql,
                count: $stat->count,
                totalMs: round($stat->totalMs, 2),
                maxMs: round($stat->maxMs, 2)
            );
        }

        usort($queries, static fn (PageAuditQuery $left, PageAuditQuery $right): int => $right->totalMs <=> $left->totalMs);
        $queries = array_slice($queries, 0, self::QUERY_LIMIT);

        $metrics = new PageAuditServerMetrics(
            route: $route,
            controller: $controller,
            totalMs: $this->milliseconds($this->requestStartedAt, $now),
            bootMs: $this->milliseconds($this->requestStartedAt, $this->kernelStartedAt),
            beforeControllerMs: $this->milliseconds($this->kernelStartedAt, $controllerStartedAt),
            controllerMs: $this->milliseconds($controllerStartedAt, $now),
            memoryPeakBytes: memory_get_peak_usage(true),
            queryCount: $this->queryCount,
            queryTimeMs: round($this->queryTimeMs, 2),
            queries: $queries,
            formErrors: $this->formErrors,
            externalCalls: $this->externalCalls,
            simulatedEffects: $this->simulatedEffects,
            exception: $this->exception
        );

        $this->isFinished = true;
        $this->queries = [];
        $this->formErrors = [];
        $this->externalCalls = [];
        $this->simulatedEffects = [];
        $this->exception = null;

        return $metrics;
    }

    public function isFinished(): bool
    {
        return $this->isFinished;
    }

    public function stop(): void
    {
        $this->requestId = null;
        $this->sandboxParams = null;
        $this->username = null;
        $this->isFinished = false;
        $this->isolation = new PageAuditIsolationModes;
    }

    private function milliseconds(float $from, float $to): float
    {
        $duration = max($to - $from, 0.0) * 1_000;

        return round($duration, 2);
    }
}
