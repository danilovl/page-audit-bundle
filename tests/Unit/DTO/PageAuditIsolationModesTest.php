<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationModes;
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use PHPUnit\Framework\TestCase;

class PageAuditIsolationModesTest extends TestCase
{
    public function testGetAndOption(): void
    {
        $modes = new PageAuditIsolationModes(['mailer' => 'dsn', 'mailer_dsn' => 'smtp://mailpit:1025']);

        $this->assertSame('dsn', $modes->get('mailer'));
        $this->assertNull($modes->get('http'));
        $this->assertSame('smtp://mailpit:1025', $modes->option('mailer_dsn'));
        $this->assertSame('', $modes->option('http_rewrite'));
    }

    public function testModeReturnsValidValue(): void
    {
        $modes = new PageAuditIsolationModes(['messenger' => 'drop']);

        $this->assertSame('drop', $modes->mode(PageAuditIsolationKey::MESSENGER));
    }

    public function testModeFallsBackToAuto(): void
    {
        $modes = new PageAuditIsolationModes(['messenger' => 'unknown']);

        $this->assertSame('sandbox', $modes->mode(PageAuditIsolationKey::MESSENGER));
        $this->assertSame('block', $modes->mode(PageAuditIsolationKey::HTTP));
    }

    public function testWithReturnsNewInstance(): void
    {
        $modes = new PageAuditIsolationModes(['http' => 'block']);

        $changed = $modes->with('http', 'allow');

        $this->assertSame('block', $modes->get('http'));
        $this->assertSame('allow', $changed->get('http'));
    }

    public function testMergePrefersOther(): void
    {
        $modes = new PageAuditIsolationModes(['http' => 'block', 'mailer' => 'record']);
        $other = new PageAuditIsolationModes(['http' => 'allow']);

        $merged = $modes->merge($other);

        $this->assertSame(['http' => 'allow', 'mailer' => 'record'], $merged->values);
    }

    public function testIsEmpty(): void
    {
        $empty = new PageAuditIsolationModes;
        $filled = $empty->with('http', 'block');

        $this->assertTrue($empty->isEmpty());
        $this->assertFalse($filled->isEmpty());
    }
}
