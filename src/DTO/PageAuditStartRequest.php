<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Enum\PageAuditRunDriver;

readonly class PageAuditStartRequest
{
    /**
     * @param list<string|null> $roles
     */
    public function __construct(
        public string $username,
        public string $baseUrl,
        public PageAuditDatabaseChoice $databaseChoice,
        public PageAuditIsolationChoice $isolationChoice,
        public array $roles = [null],
        public ?int $maxPages = null,
        public ?int $concurrency = null,
        public PageAuditRunDriver $driver = PageAuditRunDriver::PAGE,
        public ?string $transport = null
    ) {}

    public function withDriver(PageAuditRunDriver $driver, ?string $transport): self
    {
        return new self(
            username: $this->username,
            baseUrl: $this->baseUrl,
            databaseChoice: $this->databaseChoice,
            isolationChoice: $this->isolationChoice,
            roles: $this->roles,
            maxPages: $this->maxPages,
            concurrency: $this->concurrency,
            driver: $driver,
            transport: $transport
        );
    }
}
