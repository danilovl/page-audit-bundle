<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditSort,
    PageAuditStatusClass,
    PageAuditViewMode
};

readonly class PageAuditRunFilter
{
    public const array PER_PAGE_OPTIONS = [25, 50, 100, 0];

    public const int DEFAULT_PER_PAGE = 50;

    public function __construct(
        public PageAuditSort $sort = PageAuditSort::GRADE,
        public ?PageAuditGrade $grade = null,
        public ?PageAuditPageType $type = null,
        public ?PageAuditStatusClass $statusClass = null,
        public ?string $method = null,
        public ?string $search = null,
        public ?PageAuditIssueType $issue = null,
        public ?string $route = null,
        public ?string $section = null,
        public PageAuditViewMode $viewMode = PageAuditViewMode::PAGES,
        public int $pageNumber = 1,
        public int $perPage = self::DEFAULT_PER_PAGE,
        public ?int $timeFromMs = null,
        public ?int $timeToMs = null
    ) {}

    public function matches(PageAuditPage $page): bool
    {
        $isGradeMatch = $this->grade === null || $page->grade === $this->grade;
        $isTypeMatch = $this->type === null || $page->type === $this->type;
        $isIssueMatch = $this->issue === null || $this->hasIssue($page, $this->issue);
        $isStatusMatch = $this->statusClass === null || $this->statusClass->matches($page->statusCode);
        $isMethodMatch = $this->method === null || $page->method === $this->method;
        $isRouteMatch = $this->route === null || $page->route === $this->route;
        $isTimeFromMatch = $this->timeFromMs === null || $page->totalMs >= $this->timeFromMs;
        $isTimeToMatch = $this->timeToMs === null || $page->totalMs < $this->timeToMs;
        $isSearchMatch = $this->search === null || str_contains($page->url, $this->search) || str_contains($page->route, $this->search);

        return $isGradeMatch && $isTypeMatch && $isIssueMatch && $isStatusMatch && $isMethodMatch && $isRouteMatch && $isTimeFromMatch && $isTimeToMatch && $isSearchMatch;
    }

    private function hasIssue(PageAuditPage $page, PageAuditIssueType $issueType): bool
    {
        foreach ($page->issues as $issue) {
            if ($issue->type === $issueType) {
                return true;
            }
        }

        return false;
    }
}
