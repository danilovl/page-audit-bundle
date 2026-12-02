<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditDatabaseTarget
{
    public function __construct(
        public string $reference,
        public string $name,
        public PageAuditConnectionParams $params,
        public bool $isCopy,
        public string $sourceName,
        public PageAuditConnectionParams $sourceParams,
        public string $elasticsearchPrefix = ''
    ) {}
}
