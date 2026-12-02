<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIsolationProfile,
    PageAuditIsolationSettings
};
use PHPUnit\Framework\TestCase;

class PageAuditIsolationSettingsTest extends TestCase
{
    public function testFindProfileByKey(): void
    {
        $localProfile = new PageAuditIsolationProfile(key: 'local', label: 'Local');
        $ciProfile = new PageAuditIsolationProfile(key: 'ci', label: 'CI');
        $settings = new PageAuditIsolationSettings(profiles: [$localProfile, $ciProfile]);

        $this->assertSame($ciProfile, $settings->findProfile('ci'));
    }

    public function testFindProfileMissing(): void
    {
        $localProfile = new PageAuditIsolationProfile(key: 'local', label: 'Local');
        $settings = new PageAuditIsolationSettings(profiles: [$localProfile]);

        $this->assertNull($settings->findProfile('ci'));
        $this->assertNull($settings->findProfile(null));
    }
}
