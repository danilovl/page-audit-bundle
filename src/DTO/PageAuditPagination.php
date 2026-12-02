<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditPagination
{
    /**
     * @param list<int|null> $links
     */
    public function __construct(
        public int $pageNumber,
        public int $perPage,
        public int $totalCount,
        public int $pageCount,
        public array $links
    ) {}

    public function getFirstItem(): int
    {
        if ($this->totalCount === 0) {
            return 0;
        }

        $offset = ($this->pageNumber - 1) * $this->perPage;

        return $this->perPage === 0 ? 1 : $offset + 1;
    }

    public function getLastItem(): int
    {
        if ($this->perPage === 0) {
            return $this->totalCount;
        }

        $lastItem = $this->pageNumber * $this->perPage;

        return min($lastItem, $this->totalCount);
    }
}
