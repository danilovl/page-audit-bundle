<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Encoder;

use Danilovl\PageAuditBundle\Encoder\PageAuditTwigEncoder;
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditFactoryTwigExtension,
    PageAuditFactoryTwigRuntime,
    PageAuditSettingsTrait
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\{
    TwigFilter,
    TwigFunction
};

class PageAuditTwigEncoderTest extends TestCase
{
    use PageAuditSettingsTrait;

    public function testWithoutTwigReturnsNull(): void
    {
        $settings = $this->createSettings();
        $encoder = new PageAuditTwigEncoder($settings);

        $encoded = $encoder->encode('15');

        $this->assertNull($encoded);
    }

    #[DataProvider('provideNonNumberIsNotEncodedCases')]
    public function testNonNumberIsNotEncoded(string $value): void
    {
        $filter = new TwigFilter('hashids_encode', [PageAuditFactoryTwigExtension::class, 'hash']);
        $encoder = $this->createEncoder([$filter]);

        $encoded = $encoder->encode($value);

        $this->assertNull($encoded);
    }

    public function testMatchingFilterEncodes(): void
    {
        $filter = new TwigFilter('hashids_encode', [PageAuditFactoryTwigExtension::class, 'hash']);
        $encoder = $this->createEncoder([$filter]);

        $encoded = $encoder->encode('15');

        $this->assertSame('hash-15', $encoded);
    }

    public function testMatchingFunctionEncodes(): void
    {
        $function = new TwigFunction('encode_id', [PageAuditFactoryTwigExtension::class, 'hash']);
        $encoder = $this->createEncoder([], [$function]);

        $encoded = $encoder->encode('7');

        $this->assertSame('hash-7', $encoded);
    }

    public function testNotMatchingNameIsIgnored(): void
    {
        $filter = new TwigFilter('price_format', [PageAuditFactoryTwigExtension::class, 'hash']);
        $encoder = $this->createEncoder([$filter]);

        $encoded = $encoder->encode('15');

        $this->assertNull($encoded);
    }

    public function testEnvironmentFilterIsIgnored(): void
    {
        $filter = new TwigFilter('sqids', [PageAuditFactoryTwigExtension::class, 'hash'], ['needs_environment' => true]);
        $encoder = $this->createEncoder([$filter]);

        $encoded = $encoder->encode('15');

        $this->assertNull($encoded);
    }

    public function testUselessResultsAreSkipped(): void
    {
        $filters = [
            new TwigFilter('hashid_fail', [PageAuditFactoryTwigExtension::class, 'fail']),
            new TwigFilter('hashid_same', [PageAuditFactoryTwigExtension::class, 'same']),
            new TwigFilter('hashid_empty', [PageAuditFactoryTwigExtension::class, 'empty']),
            new TwigFilter('hashid', [PageAuditFactoryTwigExtension::class, 'hash'])
        ];
        $encoder = $this->createEncoder($filters);

        $encoded = $encoder->encode('3');

        $this->assertSame('hash-3', $encoded);
    }

    public function testRuntimeCallableIsResolved(): void
    {
        $filter = new TwigFilter('obfuscate_id', [PageAuditFactoryTwigRuntime::class, 'encode']);
        $encoder = $this->createEncoder([$filter], [], true);

        $encoded = $encoder->encode('9');

        $this->assertSame('runtime-9', $encoded);
    }

    public function testMissingRuntimeIsIgnored(): void
    {
        $filter = new TwigFilter('obfuscate_id', [PageAuditFactoryTwigRuntime::class, 'encode']);
        $encoder = $this->createEncoder([$filter]);

        $encoded = $encoder->encode('9');

        $this->assertNull($encoded);
    }

    public static function provideNonNumberIsNotEncodedCases(): Generator
    {
        yield 'text' => ['abc'];
        yield 'negative' => ['-5'];
        yield 'decimal' => ['1.5'];
        yield 'empty' => [''];
    }

    /**
     * @param list<TwigFilter> $filters
     * @param list<TwigFunction> $functions
     */
    private function createEncoder(
        array $filters,
        array $functions = [],
        bool $hasRuntime = false
    ): PageAuditTwigEncoder {
        $settings = $this->createSettings();
        $loader = new ArrayLoader;
        $twig = new Environment($loader);
        $extension = new PageAuditFactoryTwigExtension($filters, $functions);
        $twig->addExtension($extension);

        if ($hasRuntime) {
            $runtimeFactories = [
                PageAuditFactoryTwigRuntime::class => static fn (): PageAuditFactoryTwigRuntime => new PageAuditFactoryTwigRuntime
            ];
            $runtimeLoader = new FactoryRuntimeLoader($runtimeFactories);
            $twig->addRuntimeLoader($runtimeLoader);
        }

        return new PageAuditTwigEncoder($settings, $twig);
    }
}
