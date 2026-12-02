<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\{
    PageAuditCheckStatus,
    PageAuditRunDriver
};

readonly class PageAuditPreflight
{
    /**
     * @param list<PageAuditPreflightCheck> $checks
     */
    public function __construct(
        public array $checks,
        public PageAuditRunDriver $driver,
        public ?string $transport = null
    ) {}

    public function canStart(): bool
    {
        foreach ($this->checks as $check) {
            if ($check->status === PageAuditCheckStatus::ERROR) {
                return false;
            }
        }

        return true;
    }
}
