<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditIsolationComponent
{
    public const string MODE_COPY = 'copy';

    public const string MODE_MEMORY = 'memory';

    public const string MODE_SANDBOX = 'sandbox';

    public const string MODE_SIMULATED = 'simulated';

    public const string MODE_BLOCKED = 'blocked';

    public const string MODE_ATTRIBUTE = 'attribute';

    public const string GROUP_COPIED = 'copied';

    public const string GROUP_ISOLATED = 'isolated';

    public const string GROUP_OUTSIDE = 'outside';

    public const array GROUPS = [self::GROUP_COPIED, self::GROUP_ISOLATED, self::GROUP_OUTSIDE];

    /**
     * @param list<string> $modes
     * @param list<PageAuditIsolationExtra> $extras
     * @param array<string, string> $extraValues
     */
    public function __construct(
        public string $key,
        public string $mode,
        public string $detail = '',
        public ?string $isolationKey = null,
        public array $modes = [],
        public string $selectedMode = '',
        public array $extras = [],
        public array $extraValues = []
    ) {}

    public function isExtraVisible(PageAuditIsolationExtra $extra): bool
    {
        return $extra->mode === '*' || $extra->mode === $this->selectedMode;
    }

    public function isConfigurable(): bool
    {
        return $this->isolationKey !== null && $this->modes !== [];
    }

    public function getTitleKey(): string
    {
        return 'page_audit.isolation.' . $this->key;
    }

    public function getTextKey(): string
    {
        return 'page_audit.isolation_text.' . $this->key;
    }

    public function getGroupKey(): string
    {
        return match ($this->mode) {
            self::MODE_COPY => self::GROUP_COPIED,
            self::MODE_SIMULATED, self::MODE_BLOCKED => self::GROUP_OUTSIDE,
            default => self::GROUP_ISOLATED
        };
    }

    public function getModeKey(): string
    {
        return 'page_audit.isolation_mode.' . $this->mode;
    }
}
