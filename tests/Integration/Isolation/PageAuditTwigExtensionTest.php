<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Isolation;

use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

class PageAuditTwigExtensionTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('provideFormatsValueCases')]
    public function testFormatsValue(
        string $template,
        array $context,
        string $expected
    ): void
    {
        $result = $this->render($template, $context);

        $this->assertSame($expected, $result);
    }

    public function testHighlightsSql(): void
    {
        $context = ['sql' => "SELECT name FROM product WHERE note = '<b>' AND id = 5"];

        $result = $this->render('{{ sql | page_audit_sql }}', $context);

        $this->assertStringContainsString('<span class="pa-sql-keyword">SELECT</span>', $result);
        $this->assertStringContainsString("\n<span class=\"pa-sql-keyword\">FROM</span>", $result);
        $this->assertStringContainsString('<span class="pa-sql-string">&#039;&lt;b&gt;&#039;</span>', $result);
        $this->assertStringContainsString('<span class="pa-sql-number">5</span>', $result);
        $this->assertStringNotContainsString('<b>', $result);
    }

    public function testBuildsAssetUrl(): void
    {
        $result = $this->render("{{ page_audit_asset('page-audit.css') }}", []);

        $this->assertMatchesRegularExpression('~^/bundles/pageaudit/page-audit\.css\?v=\d+$~', $result);
    }

    public function testAssetWithoutFileHasNoVersion(): void
    {
        $result = $this->render("{{ page_audit_asset('missing.css') }}", []);

        $this->assertSame('/bundles/pageaudit/missing.css', $result);
    }

    public function testProvidesGlobals(): void
    {
        $template = '{{ page_audit_layout }}';

        $result = $this->render($template, []);

        $this->assertSame('@PageAudit/layout.html.twig', $result);
    }

    public static function provideFormatsValueCases(): Generator
    {
        yield 'bytes' => [
            '{{ value | page_audit_bytes }}',
            ['value' => 512],
            '512 B'
        ];
        yield 'kilobytes' => [
            '{{ value | page_audit_bytes }}',
            ['value' => 1_536],
            '1.5 KB'
        ];
        yield 'megabytes' => [
            '{{ value | page_audit_bytes }}',
            ['value' => 4_194_304],
            '4.0 MB'
        ];
        yield 'short milliseconds' => [
            '{{ value | page_audit_ms }}',
            ['value' => 5],
            '5.0 ms'
        ];
        yield 'long milliseconds' => [
            '{{ value | page_audit_ms }}',
            ['value' => 1_234.4],
            '1 234 ms'
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $source, array $context): string
    {
        $twig = static::getContainer()->get('twig');
        $this->assertInstanceOf(Environment::class, $twig);
        $template = $twig->createTemplate($source);

        return $template->render($context);
    }
}
