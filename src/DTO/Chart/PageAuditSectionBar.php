<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO\Chart;

use Danilovl\PageAuditBundle\Enum\PageAuditGrade;

class PageAuditSectionBar
{
    public int $goodCount = 0;

    public int $warningCount = 0;

    public int $criticalCount = 0;

    public float $goodPercent = 0.0;

    public float $warningPercent = 0.0;

    public float $criticalPercent = 0.0;

    public float $widthPercent = 0.0;

    public function __construct(public string $section) {}

    public function add(PageAuditGrade $grade): void
    {
        match ($grade) {
            PageAuditGrade::GOOD => $this->goodCount++,
            PageAuditGrade::WARNING => $this->warningCount++,
            PageAuditGrade::CRITICAL => $this->criticalCount++
        };
    }

    public function getTotal(): int
    {
        return $this->goodCount + $this->warningCount + $this->criticalCount;
    }

    public function calculate(int $maxTotal): void
    {
        $total = max($this->getTotal(), 1);
        $this->goodPercent = round($this->goodCount / $total * 100, 2);
        $this->warningPercent = round($this->warningCount / $total * 100, 2);
        $this->criticalPercent = round($this->criticalCount / $total * 100, 2);
        $this->widthPercent = round($this->getTotal() / max($maxTotal, 1) * 100, 2);
    }
}
