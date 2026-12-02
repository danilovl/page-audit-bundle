<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditIsolationProfile
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $services
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $headers = [],
        public array $services = []
    ) {}
}
