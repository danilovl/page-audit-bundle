<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditGuessUrl
{
    /**
     * @param list<string> $missing
     */
    public function __construct(
        public ?string $url,
        public array $missing,
        public bool $isFromDatabase,
        public bool $hasNoRecords = false
    ) {}
}
