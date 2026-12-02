<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditDatabaseStatus
{
    public function __construct(
        public PageAuditDatabase $database,
        public bool $isConnected,
        public bool $isSupported,
        public bool $canCreate,
        public bool $isSandboxConnected,
        public ?string $error = null,
        public ?string $platform = null
    ) {}

    public function canCopy(): bool
    {
        return $this->database->isCopySource && $this->isConnected && $this->isSupported && $this->canCreate && $this->error === null;
    }

    public function canUseExisting(): bool
    {
        return $this->database->isExisting && $this->isConnected;
    }

    public function canUseSandbox(): bool
    {
        return $this->database->isCopySource && $this->isSandboxConnected;
    }
}
