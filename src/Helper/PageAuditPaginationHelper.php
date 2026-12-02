<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

use Danilovl\PageAuditBundle\DTO\PageAuditPagination;

class PageAuditPaginationHelper
{
    private const int LINK_RADIUS = 2;

    public static function create(
        int $pageNumber,
        int $perPage,
        int $totalCount
    ): PageAuditPagination {
        $pageCount = $perPage === 0 ? 1 : (int) ceil($totalCount / $perPage);
        $pageCount = max($pageCount, 1);
        $currentPage = min(max($pageNumber, 1), $pageCount);

        $links = [];
        $previous = 0;
        for ($page = 1; $page <= $pageCount; $page++) {
            $isEdge = $page === 1 || $page === $pageCount;
            $isNear = abs($page - $currentPage) <= self::LINK_RADIUS;

            if (!$isEdge && !$isNear) {
                continue;
            }

            if ($page - $previous > 1) {
                $links[] = null;
            }

            $links[] = $page;
            $previous = $page;
        }

        return new PageAuditPagination(
            pageNumber: $currentPage,
            perPage: $perPage,
            totalCount: $totalCount,
            pageCount: $pageCount,
            links: $links
        );
    }

    /**
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    public static function slice(PageAuditPagination $pagination, array $items): array
    {
        if ($pagination->perPage === 0) {
            return $items;
        }

        $offset = ($pagination->pageNumber - 1) * $pagination->perPage;

        return array_slice($items, $offset, $pagination->perPage);
    }
}
