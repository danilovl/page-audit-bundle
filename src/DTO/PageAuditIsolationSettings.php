<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditIsolationSettings
{
    public const string MODE_AUTO = 'auto';

    public const string MODE_MANUAL = 'manual';

    /**
     * @param array<string, string> $services
     * @param list<PageAuditIsolationProfile> $profiles
     */
    public function __construct(
        public string $mode = self::MODE_AUTO,
        public array $services = [],
        public array $profiles = []
    ) {}

    public function findProfile(?string $key): ?PageAuditIsolationProfile
    {
        foreach ($this->profiles as $profile) {
            if ($profile->key === $key) {
                return $profile;
            }
        }

        return null;
    }
}
