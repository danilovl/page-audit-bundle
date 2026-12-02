<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\PageAuditGrade;

class PageAuditRouteGroup
{
    public int $pageCount = 0;

    public PageAuditGrade $grade = PageAuditGrade::GOOD;

    public float $maxMs = 0.0;

    public int $maxQueries = 0;

    public int $maxRepeat = 0;

    /**
     * @var array<int, int>
     */
    public array $statusCounts = [];

    /**
     * @var array<string, PageAuditIssueCount>
     */
    public array $issueCounts = [];

    /**
     * @var array<string, int>
     */
    public array $methodCounts = [];

    /**
     * @var array<string, int>
     */
    public array $routeCounts = [];

    public function __construct(
        public string $label,
        public PageAuditPage $firstPage
    ) {}

    public function add(PageAuditPage $page): void
    {
        $this->pageCount++;
        $isWorse = $page->grade->weight() > $this->grade->weight();
        $this->grade = $isWorse ? $page->grade : $this->grade;
        $this->maxMs = max($this->maxMs, $page->totalMs);
        $this->maxQueries = max($this->maxQueries, $page->queryCount);
        $this->maxRepeat = max($this->maxRepeat, $page->maxQueryRepeat);

        $method = $page->method;
        $this->methodCounts[$method] = ($this->methodCounts[$method] ?? 0) + 1;
        $route = $page->route;
        $this->routeCounts[$route] = ($this->routeCounts[$route] ?? 0) + 1;

        $statusCode = $page->statusCode;
        $this->statusCounts[$statusCode] = ($this->statusCounts[$statusCode] ?? 0) + 1;
        ksort($this->statusCounts);

        foreach ($page->issues as $issue) {
            $typeKey = $issue->type->value;
            $issueCount = $this->issueCounts[$typeKey] ?? new PageAuditIssueCount($issue->type);
            $issueCount->add($issue);
            $this->issueCounts[$typeKey] = $issueCount;
        }
    }

    public function getRouteCount(): int
    {
        return count($this->routeCounts);
    }
}
