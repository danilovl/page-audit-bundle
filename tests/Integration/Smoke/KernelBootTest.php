<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Smoke;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class KernelBootTest extends KernelTestCase
{
    public function testSettingsAreRegistered(): void
    {
        self::bootKernel();
        $settings = self::getContainer()->get(PageAuditSettings::class);

        $this->assertInstanceOf(PageAuditSettings::class, $settings);
    }
}
