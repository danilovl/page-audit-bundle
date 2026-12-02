<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditUrlSource;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditUrlSourceTest extends TestCase
{
    #[DataProvider('provideSourceValuesCases')]
    public function testSourceValues(
        PageAuditUrlSource $source,
        string $transKey,
        bool $isGuessed
    ): void {
        $actualTransKey = $source->transKey();
        $actualIsGuessed = $source->isGuessed();

        $this->assertSame($transKey, $actualTransKey);
        $this->assertSame($isGuessed, $actualIsGuessed);
    }

    public static function provideSourceValuesCases(): Generator
    {
        yield 'route' => [PageAuditUrlSource::ROUTE, 'page_audit.source.route', false];
        yield 'link' => [PageAuditUrlSource::LINK, 'page_audit.source.link', false];
        yield 'guess' => [PageAuditUrlSource::GUESS, 'page_audit.source.guess', true];
        yield 'database' => [PageAuditUrlSource::DATABASE, 'page_audit.source.database', true];
        yield 'form' => [PageAuditUrlSource::FORM, 'page_audit.source.form', false];
        yield 'openapi' => [PageAuditUrlSource::OPENAPI, 'page_audit.source.openapi', false];
        yield 'empty body' => [PageAuditUrlSource::EMPTY_BODY, 'page_audit.source.empty_body', false];
        yield 'scenario' => [PageAuditUrlSource::SCENARIO, 'page_audit.source.scenario', false];
        yield 'code' => [PageAuditUrlSource::CODE, 'page_audit.source.code', false];
    }
}
