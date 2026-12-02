<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Model;

use Danilovl\PageAuditBundle\DTO\PageAuditRunFilter;
use Symfony\Component\Serializer\Attribute\SerializedName;

readonly class PageAuditReportQuery
{
    public function __construct(
        public string $sort = '',
        public string $grade = '',
        public string $type = '',
        public string $status = '',
        public string $issue = '',
        public string $route = '',
        public string $section = '',
        public string $view = '',
        public string $method = '',
        public string $search = '',
        public int $p = 1,
        public int $limit = PageAuditRunFilter::DEFAULT_PER_PAGE,
        #[SerializedName('time_from')]
        public ?int $timeFrom = null,
        #[SerializedName('time_to')]
        public ?int $timeTo = null
    ) {}
}
