<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditIsolationComponent,
    PageAuditIsolationExtra
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditIsolationComponentTest extends TestCase
{
    #[DataProvider('provideGroupKeyCases')]
    public function testGroupKey(string $mode, string $expected): void
    {
        $component = new PageAuditIsolationComponent(key: 'database', mode: $mode);

        $this->assertSame($expected, $component->getGroupKey());
    }

    public function testTranslationKeys(): void
    {
        $component = new PageAuditIsolationComponent(key: 'mailer', mode: 'memory');

        $this->assertSame('page_audit.isolation.mailer', $component->getTitleKey());
        $this->assertSame('page_audit.isolation_text.mailer', $component->getTextKey());
        $this->assertSame('page_audit.isolation_mode.memory', $component->getModeKey());
    }

    /**
     * @param list<string> $modes
     */
    #[DataProvider('provideIsConfigurableCases')]
    public function testIsConfigurable(
        ?string $isolationKey,
        array $modes,
        bool $expected
    ): void {
        $component = new PageAuditIsolationComponent(
            key: 'mailer',
            mode: 'memory',
            isolationKey: $isolationKey,
            modes: $modes
        );

        $this->assertSame($expected, $component->isConfigurable());
    }

    public function testExtraVisibility(): void
    {
        $component = new PageAuditIsolationComponent(
            key: 'mailer',
            mode: 'memory',
            selectedMode: 'dsn'
        );
        $dsnExtra = new PageAuditIsolationExtra(option: 'mailer_dsn', mode: 'dsn');
        $anyExtra = new PageAuditIsolationExtra(option: 'http_allow_hosts', mode: '*');
        $urlExtra = new PageAuditIsolationExtra(option: 'mercure_url', mode: 'url');

        $this->assertTrue($component->isExtraVisible($dsnExtra));
        $this->assertTrue($component->isExtraVisible($anyExtra));
        $this->assertFalse($component->isExtraVisible($urlExtra));
    }

    public static function provideGroupKeyCases(): Generator
    {
        yield 'copy' => [PageAuditIsolationComponent::MODE_COPY, 'copied'];
        yield 'simulated' => [PageAuditIsolationComponent::MODE_SIMULATED, 'outside'];
        yield 'blocked' => [PageAuditIsolationComponent::MODE_BLOCKED, 'outside'];
        yield 'memory' => [PageAuditIsolationComponent::MODE_MEMORY, 'isolated'];
        yield 'sandbox' => [PageAuditIsolationComponent::MODE_SANDBOX, 'isolated'];
        yield 'attribute' => [PageAuditIsolationComponent::MODE_ATTRIBUTE, 'isolated'];
    }

    public static function provideIsConfigurableCases(): Generator
    {
        yield 'key and modes' => [
            'mailer',
            ['record', 'dsn'],
            true
        ];
        yield 'no key' => [
            null,
            ['record', 'dsn'],
            false
        ];
        yield 'no modes' => [
            'mailer',
            [],
            false
        ];
    }
}
