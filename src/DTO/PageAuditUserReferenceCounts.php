<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

class PageAuditUserReferenceCounts
{
    /**
     * @var array<string, int>
     */
    private array $counts = [];

    public function add(string $userId, int $total): void
    {
        $this->counts[$userId] = ($this->counts[$userId] ?? 0) + $total;
    }

    public function get(string $userId): int
    {
        return $this->counts[$userId] ?? 0;
    }
}
