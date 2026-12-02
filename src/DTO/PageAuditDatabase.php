<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditDatabase
{
    public const string COPY_PREFIX = 'copy:';

    public const string DATABASE_PREFIX = 'db:';

    public function __construct(
        public string $key,
        public string $name,
        public ?string $url,
        public bool $isCopySource,
        public string $sandboxName,
        public bool $isExisting,
        public string $elasticsearchPrefix = ''
    ) {}

    public function getCopyReference(): string
    {
        return self::COPY_PREFIX . $this->key;
    }

    public function getDatabaseReference(): string
    {
        return self::DATABASE_PREFIX . $this->key;
    }
}
