<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\PageAuditRunFilter;
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditSort,
    PageAuditStatusClass,
    PageAuditViewMode
};
use Danilovl\PageAuditBundle\Model\PageAuditReportQuery;

readonly class PageAuditRunFilterFactory
{
    public function fromQuery(PageAuditReportQuery $query): PageAuditRunFilter
    {
        $method = mb_strtoupper($query->method);
        $search = mb_trim($query->search);
        $route = mb_trim($query->route);
        $section = mb_trim($query->section);
        $isPerPageAllowed = in_array($query->limit, PageAuditRunFilter::PER_PAGE_OPTIONS, true);

        return new PageAuditRunFilter(
            sort: PageAuditSort::tryFrom($query->sort) ?? PageAuditSort::GRADE,
            grade: PageAuditGrade::tryFrom($query->grade),
            type: PageAuditPageType::tryFrom($query->type),
            statusClass: PageAuditStatusClass::tryFrom($query->status),
            method: $method === '' ? null : $method,
            search: $search === '' ? null : $search,
            issue: PageAuditIssueType::tryFrom($query->issue),
            route: $route === '' ? null : $route,
            section: $section === '' ? null : $section,
            viewMode: PageAuditViewMode::tryFrom($query->view) ?? PageAuditViewMode::PAGES,
            pageNumber: $query->p,
            perPage: $isPerPageAllowed ? $query->limit : PageAuditRunFilter::DEFAULT_PER_PAGE,
            timeFromMs: $query->timeFrom,
            timeToMs: $query->timeTo
        );
    }
}
