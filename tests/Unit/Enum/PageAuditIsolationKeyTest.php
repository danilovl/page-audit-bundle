<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationExtra;
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditIsolationKeyTest extends TestCase
{
    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideModesCases')]
    public function testModes(PageAuditIsolationKey $key, array $expected): void
    {
        $modes = $key->modes();

        $this->assertSame($expected, $modes);
    }

    #[DataProvider('provideAutoModeIsFirstCases')]
    public function testAutoModeIsFirst(PageAuditIsolationKey $key, string $expected): void
    {
        $autoMode = $key->autoMode();

        $this->assertSame($expected, $autoMode);
    }

    public function testIsModeChecksList(): void
    {
        $isMessengerDrop = PageAuditIsolationKey::MESSENGER->isMode(PageAuditIsolationKey::MODE_DROP);
        $isMailerDrop = PageAuditIsolationKey::MAILER->isMode(PageAuditIsolationKey::MODE_DROP);
        $isHttpAllow = PageAuditIsolationKey::HTTP->isMode('allow');
        $isHttpUnknown = PageAuditIsolationKey::HTTP->isMode('unknown');
        $isHttpUppercase = PageAuditIsolationKey::HTTP->isMode('BLOCK');

        $this->assertTrue($isMessengerDrop);
        $this->assertFalse($isMailerDrop);
        $this->assertTrue($isHttpAllow);
        $this->assertFalse($isHttpUnknown);
        $this->assertFalse($isHttpUppercase);
    }

    /**
     * @param list<string> $expectedOptions
     */
    #[DataProvider('provideExtrasCases')]
    public function testExtras(PageAuditIsolationKey $key, array $expectedOptions): void
    {
        $extras = $key->extras();

        $options = array_map(static fn (PageAuditIsolationExtra $extra): string => $extra->option, $extras);
        $this->assertSame($expectedOptions, $options);

        foreach ($extras as $extra) {
            $this->assertContains($extra->option, PageAuditIsolationKey::OPTIONS);

            if ($extra->mode === '*') {
                continue;
            }

            $isMode = $key->isMode($extra->mode);
            $this->assertTrue($isMode, $extra->option);
        }
    }

    public function testMessengerTransportExtra(): void
    {
        $extras = PageAuditIsolationKey::MESSENGER->extras();

        $transportExtra = $extras[0];
        $this->assertSame(PageAuditIsolationKey::MODE_TRANSPORT, $transportExtra->mode);
        $this->assertSame('', $transportExtra->placeholder);
        $this->assertTrue($transportExtra->isTransportSelect);
        $this->assertFalse($extras[1]->isTransportSelect);
        $this->assertSame('page_audit.isolation_extra.messenger_transport', $transportExtra->getLabelKey());
    }

    public function testEveryOptionHasExtra(): void
    {
        $options = [];
        foreach (PageAuditIsolationKey::cases() as $key) {
            $extras = $key->extras();
            foreach ($extras as $extra) {
                $options[] = $extra->option;
            }
        }

        sort($options);
        $expected = PageAuditIsolationKey::OPTIONS;
        sort($expected);
        $this->assertSame($expected, $options);
    }

    public static function provideModesCases(): Generator
    {
        yield 'doctrine cache' => [
            PageAuditIsolationKey::DOCTRINE_CACHE,
            ['memory', 'dsn', 'shared']
        ];
        yield 'elasticsearch' => [
            PageAuditIsolationKey::ELASTICSEARCH,
            ['copy', 'url', 'shared']
        ];
        yield 'messenger' => [
            PageAuditIsolationKey::MESSENGER,
            ['sandbox', 'drop', 'transport', 'dsn', 'real']
        ];
        yield 'mailer' => [
            PageAuditIsolationKey::MAILER,
            ['record', 'dsn', 'real']
        ];
        yield 'mercure' => [
            PageAuditIsolationKey::MERCURE,
            ['record', 'url', 'real']
        ];
        yield 'aws' => [
            PageAuditIsolationKey::AWS,
            ['simulate_writes', 'block', 'endpoint', 'real']
        ];
        yield 'http' => [
            PageAuditIsolationKey::HTTP,
            ['block', 'allow']
        ];
    }

    public static function provideAutoModeIsFirstCases(): Generator
    {
        yield 'doctrine cache' => [PageAuditIsolationKey::DOCTRINE_CACHE, 'memory'];
        yield 'elasticsearch' => [PageAuditIsolationKey::ELASTICSEARCH, 'copy'];
        yield 'messenger' => [PageAuditIsolationKey::MESSENGER, 'sandbox'];
        yield 'mailer' => [PageAuditIsolationKey::MAILER, 'record'];
        yield 'mercure' => [PageAuditIsolationKey::MERCURE, 'record'];
        yield 'aws' => [PageAuditIsolationKey::AWS, 'simulate_writes'];
        yield 'http' => [PageAuditIsolationKey::HTTP, 'block'];
    }

    public static function provideExtrasCases(): Generator
    {
        yield 'doctrine cache' => [
            PageAuditIsolationKey::DOCTRINE_CACHE,
            ['doctrine_cache_dsn']
        ];
        yield 'elasticsearch' => [
            PageAuditIsolationKey::ELASTICSEARCH,
            ['elasticsearch_url']
        ];
        yield 'messenger' => [
            PageAuditIsolationKey::MESSENGER,
            ['messenger_transport', 'messenger_dsn']
        ];
        yield 'mailer' => [
            PageAuditIsolationKey::MAILER,
            ['mailer_dsn']
        ];
        yield 'mercure' => [
            PageAuditIsolationKey::MERCURE,
            ['mercure_url', 'mercure_jwt']
        ];
        yield 'aws' => [
            PageAuditIsolationKey::AWS,
            ['aws_endpoint']
        ];
        yield 'http' => [
            PageAuditIsolationKey::HTTP,
            ['http_allow_hosts', 'http_rewrite']
        ];
    }
}
