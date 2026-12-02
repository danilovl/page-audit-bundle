<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditValueHeuristics
{
    /**
     * @param array<string, string> $dates
     * @param list<string> $dateFormats
     * @param array<string, string> $formats
     * @param array<string, string> $numbers
     * @param array<string, string> $texts
     */
    public function __construct(
        public array $dates,
        public array $dateFormats,
        public array $formats,
        public array $numbers,
        public array $texts,
        public string $localePattern,
        public string $searchPattern,
        public string $searchValue,
        public string $currentPasswordPattern,
        public string $newPasswordPattern,
        public string $newPasswordSuffix,
        public string $amountPattern,
        public string $amountValue,
        public string $ratePattern,
        public string $rateValue,
        public string $defaultText
    ) {}
}
