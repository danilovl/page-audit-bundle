<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO\Chart;

use Danilovl\PageAuditBundle\Enum\PageAuditGrade;

class PageAuditHistogramBar
{
    public int $count = 0;

    public int $goodCount = 0;

    public int $warningCount = 0;

    public int $criticalCount = 0;

    public float $goodPercent = 0.0;

    public float $warningPercent = 0.0;

    public float $criticalPercent = 0.0;

    public bool $hasMedian = false;

    public bool $hasP95 = false;

    public function __construct(
        public string $label,
        public int $fromMs,
        public ?int $toMs
    ) {}

    public function contains(float $milliseconds): bool
    {
        $isAbove = $milliseconds >= $this->fromMs;
        $isBelow = $this->toMs === null || $milliseconds < $this->toMs;

        return $isAbove && $isBelow;
    }

    public function add(PageAuditGrade $grade): void
    {
        $this->count++;
        match ($grade) {
            PageAuditGrade::GOOD => $this->goodCount++,
            PageAuditGrade::WARNING => $this->warningCount++,
            PageAuditGrade::CRITICAL => $this->criticalCount++
        };
    }

    public function calculate(int $maxCount): void
    {
        $divider = max($maxCount, 1);
        $this->goodPercent = round($this->goodCount / $divider * 100, 2);
        $this->warningPercent = round($this->warningCount / $divider * 100, 2);
        $this->criticalPercent = round($this->criticalCount / $divider * 100, 2);
    }
}
