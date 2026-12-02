<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditFindingKind,
    PageAuditGrade
};

class PageAuditFinding
{
    private const int EXAMPLE_LIMIT = 5;

    /**
     * @var list<PageAuditPage>
     */
    public array $examples = [];

    /**
     * @var array<int, bool>
     */
    private array $pageIndexes = [];

    public int $pageCount = 0;

    public float $maxValue = 0.0;

    public float $totalValue = 0.0;

    public bool $hasIssue = false;

    public function __construct(
        public readonly PageAuditFindingKind $kind,
        public PageAuditGrade $grade,
        public readonly string $title,
        public readonly string $detail = '',
        public readonly ?string $location = null
    ) {}

    public function add(
        PageAuditPage $page,
        float $value,
        PageAuditGrade $grade
    ): void {
        $this->maxValue = max($this->maxValue, $value);
        $this->totalValue += $value;

        $isWorse = $grade->weight() > $this->grade->weight();
        if ($isWorse) {
            $this->grade = $grade;
        }

        $pageIndex = $page->index;
        $isSeen = isset($this->pageIndexes[$pageIndex]);
        if ($isSeen) {
            return;
        }

        $this->pageIndexes[$pageIndex] = true;
        $this->pageCount++;
        $this->hasIssue = $this->hasIssue || $this->pageHasIssue($page);

        $hasRoom = count($this->examples) < self::EXAMPLE_LIMIT;
        if ($hasRoom) {
            $this->examples[] = $page;
        }
    }

    private function pageHasIssue(PageAuditPage $page): bool
    {
        $issueType = $this->kind->issueType();
        foreach ($page->issues as $issue) {
            if ($issue->type === $issueType) {
                return true;
            }
        }

        return false;
    }
}
