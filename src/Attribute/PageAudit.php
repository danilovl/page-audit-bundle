<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
readonly class PageAudit
{
    /**
     * @param array<string, string> $params
     * @param array<string, string> $query
     * @param array<string, string> $form
     * @param array<mixed> $json
     * @param array<string, string> $files
     */
    public function __construct(
        public array $params = [],
        public array $query = [],
        public array $form = [],
        public array $json = [],
        public array $files = [],
        public ?string $method = null,
        public ?string $formId = null,
        public bool $bearer = false,
        public bool $skip = false
    ) {}
}
