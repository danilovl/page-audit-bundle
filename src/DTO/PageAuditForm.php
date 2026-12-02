<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditForm
{
    /**
     * @param list<PageAuditFormField> $fields
     * @param list<PageAuditFormField> $fileFields
     */
    public function __construct(
        public string $method,
        public string $action,
        public array $fields,
        public array $fileFields,
        public ?string $id = null
    ) {}
}
