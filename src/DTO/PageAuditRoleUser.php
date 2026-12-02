<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditRoleUser
{
    /**
     * @param list<string> $roles
     */
    public function __construct(
        public string $id,
        public string $username,
        public string $role,
        public int $score,
        public array $roles = []
    ) {}

    public function note(): string
    {
        return $this->role . ' · ' . $this->score;
    }
}
