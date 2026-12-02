<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Attribute\PageAudit;

readonly class PageAuditScenario
{
    /**
     * @param array<string, string> $params
     * @param array<string, string> $query
     * @param array<string, string> $form
     * @param array<mixed> $json
     * @param array<string, string> $files
     */
    public function __construct(
        public string $route,
        public array $params = [],
        public array $query = [],
        public array $form = [],
        public array $json = [],
        public array $files = [],
        public bool $isBearer = false,
        public ?string $method = null,
        public ?string $formId = null,
        public bool $isSkipped = false
    ) {}

    public static function fromAttribute(string $route, PageAudit $attribute): self
    {
        return new self(
            route: $route,
            params: $attribute->params,
            query: $attribute->query,
            form: $attribute->form,
            json: $attribute->json,
            files: $attribute->files,
            isBearer: $attribute->bearer,
            method: $attribute->method === null ? null : mb_strtoupper($attribute->method),
            formId: $attribute->formId,
            isSkipped: $attribute->skip
        );
    }

    public function hasBody(): bool
    {
        return $this->form !== [] || $this->json !== [] || $this->files !== [];
    }
}
