<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO\Api;

readonly class PageAuditStatusApiResponse
{
    public function __construct(
        public string $id,
        public string $status,
        public string $statusLabel,
        public string $statusTone,
        public bool $isActive,
        public string $driver,
        public string $phaseLabel,
        public float $progress,
        public string $progressText,
        public string $processedText,
        public string $durationText,
        public int $pageCount,
        public int $queueCount,
        public ?int $durationSeconds,
        public bool $canResume
    ) {}
}
