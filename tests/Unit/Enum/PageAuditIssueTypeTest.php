<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Enum;

use Danilovl\PageAuditBundle\Enum\PageAuditIssueType;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditIssueTypeTest extends TestCase
{
    #[DataProvider('provideKeysUseValueCases')]
    public function testKeysUseValue(PageAuditIssueType $type): void
    {
        $transKey = $type->transKey();
        $helpKey = $type->helpKey();

        $expectedTransKey = 'page_audit.issue.' . $type->value;
        $expectedHelpKey = 'page_audit.issue_help.' . $type->value;
        $this->assertSame($expectedTransKey, $transKey);
        $this->assertSame($expectedHelpKey, $helpKey);
    }

    public function testSlowQueryKeys(): void
    {
        $transKey = PageAuditIssueType::SLOW_QUERY->transKey();
        $helpKey = PageAuditIssueType::SLOW_QUERY->helpKey();

        $this->assertSame('page_audit.issue.slow_query', $transKey);
        $this->assertSame('page_audit.issue_help.slow_query', $helpKey);
    }

    public static function provideKeysUseValueCases(): Generator
    {
        foreach (PageAuditIssueType::cases() as $type) {
            yield $type->value => [$type];
        }
    }
}
