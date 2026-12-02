<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditIsolationKey,
    PageAuditRunDriver,
    PageAuditRunMode,
    PageAuditRunPhase,
    PageAuditRunStatus
};
use DateTimeImmutable;

class PageAuditRun
{
    /**
     * @param list<PageAuditQueueItem> $queue
     * @param list<PageAuditQueueItem> $forms
     * @param list<PageAuditQueueItem> $deleteQueue
     * @param array<string, bool> $visitedUrls
     * @param array<string, int> $routeCounts
     * @param array<string, string> $learnedParameters
     * @param array<string, string> $learnedValues
     * @param array<string, string> $csrfTokens
     * @param list<PageAuditValues> $lanes
     * @param list<PageAuditPage> $pages
     * @param list<PageAuditSkippedRoute> $skippedRoutes
     * @param list<string> $isolationNotes
     * @param list<string> $userRoles
     * @param array<string, string> $requestHeaders
     */
    public function __construct(
        public string $id,
        public PageAuditRunStatus $status,
        public string $username,
        public string $baseUrl,
        public string $environment,
        public int $maxPages,
        public DateTimeImmutable $createdAt,
        public PageAuditRunMode $mode = PageAuditRunMode::READ,
        public PageAuditRunPhase $phase = PageAuditRunPhase::READ,
        public ?string $sandboxDatabase = null,
        public ?string $sourceDatabase = null,
        public ?string $databaseReference = null,
        public bool $isDatabaseCopied = true,
        public ?string $userId = null,
        public ?string $userClass = null,
        public ?string $role = null,
        public ?string $userNote = null,
        public ?string $previousRunId = null,
        public string $password = '',
        public int $concurrency = 1,
        public int $plannedTotal = 0,
        public int $processedCount = 0,
        public ?DateTimeImmutable $startedAt = null,
        public ?DateTimeImmutable $finishedAt = null,
        public ?DateTimeImmutable $updatedAt = null,
        public array $queue = [],
        public array $forms = [],
        public array $deleteQueue = [],
        public bool $isRechecked = false,
        public array $visitedUrls = [],
        public array $routeCounts = [],
        public array $learnedParameters = [],
        public array $learnedValues = [],
        public array $csrfTokens = [],
        public bool $isGuessed = false,
        public array $lanes = [],
        public array $pages = [],
        public array $skippedRoutes = [],
        public ?string $error = null,
        public array $isolationNotes = [],
        public array $userRoles = [],
        public int $requestCount = 0,
        public string $isolationMode = 'auto',
        public PageAuditIsolationModes $isolation = new PageAuditIsolationModes,
        public ?string $profile = null,
        public array $requestHeaders = [],
        public PageAuditRunDriver $driver = PageAuditRunDriver::PAGE,
        public ?string $transport = null
    ) {}

    public function getLaneCookies(int $lane): PageAuditValues
    {
        return $this->lanes[$lane] ?? new PageAuditValues;
    }

    public function setLaneCookies(int $lane, PageAuditValues $cookies): void
    {
        $laneCount = count($this->lanes);
        for ($index = $laneCount; $index <= $lane; $index++) {
            $this->lanes[] = new PageAuditValues;
        }

        $lanes = $this->lanes;
        $lanes[$lane] = $cookies;
        $this->lanes = array_values($lanes);
    }

    public function getPageCount(): int
    {
        return count($this->pages);
    }

    public function getQueueCount(): int
    {
        return count($this->queue) + count($this->deleteQueue);
    }

    public function updateProcessedCount(): void
    {
        $handledCount = $this->getPageCount() + count($this->skippedRoutes);
        $this->processedCount = max($this->processedCount, $handledCount);
    }

    public function getDoneCount(): int
    {
        $handledCount = $this->getPageCount() + count($this->skippedRoutes);
        $doneCount = max($this->processedCount, $handledCount);

        $isFinished = $this->status === PageAuditRunStatus::FINISHED;

        return $isFinished ? max($doneCount, $this->plannedTotal) : $doneCount;
    }

    public function getTotalCount(): int
    {
        $doneCount = $this->getDoneCount();

        return max($this->plannedTotal, $doneCount);
    }

    public function getProgress(): float
    {
        if (!$this->status->isActive()) {
            return 100.0;
        }

        $totalCount = $this->getTotalCount();
        if ($totalCount === 0) {
            return 0.0;
        }

        $doneCount = $this->getDoneCount();
        $progress = $doneCount / $totalCount * 100;

        return round(min($progress, 99.0), 1);
    }

    /**
     * @return list<string>
     */
    public function getIsolationChanges(): array
    {
        $changes = [];
        foreach (PageAuditIsolationKey::cases() as $key) {
            $keyName = $key->value;
            $mode = $this->isolation->get($keyName) ?? $key->autoMode();

            if ($mode !== $key->autoMode()) {
                $changes[] = $key->value . ': ' . $mode;
            }
        }

        return $changes;
    }

    public function isPageDriven(): bool
    {
        return $this->driver->isPage();
    }

    public function getRequestLimit(): int
    {
        return max($this->plannedTotal, $this->maxPages) * 10 + 1_000;
    }

    public function isWaiting(): bool
    {
        return $this->status === PageAuditRunStatus::QUEUED && $this->previousRunId !== null;
    }

    public function isStalled(int $stalledSeconds): bool
    {
        $isWaiting = $this->isWaiting();
        if (!$this->status->isActive() || $isWaiting) {
            return false;
        }

        $lastUpdate = $this->updatedAt ?? $this->createdAt;
        $idleSeconds = time() - $lastUpdate->getTimestamp();

        return $idleSeconds > $stalledSeconds;
    }

    public function canResume(int $idleSeconds): bool
    {
        $isFailed = $this->status === PageAuditRunStatus::FAILED;
        $isIdle = $this->isStalled($idleSeconds);

        return $isFailed || $isIdle;
    }

    public function getDurationSeconds(): ?int
    {
        if ($this->startedAt === null) {
            return null;
        }

        $end = $this->finishedAt ?? new DateTimeImmutable;

        return $end->getTimestamp() - $this->startedAt->getTimestamp();
    }
}
