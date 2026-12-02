<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\Helper\PageAuditDatabaseHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditDatabaseHelperTest extends TestCase
{
    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('provideDatabaseReadsNameCases')]
    public function testDatabaseReadsName(array $params, ?string $expected): void
    {
        $database = PageAuditDatabaseHelper::database($params);

        $this->assertSame($expected, $database);
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('provideFileDatabaseDetectionCases')]
    public function testFileDatabaseDetection(array $params, bool $expected): void
    {
        $isFileDatabase = PageAuditDatabaseHelper::isFileDatabase($params);

        $this->assertSame($expected, $isFileDatabase);
    }

    #[DataProvider('provideSandboxNameAddsSuffixCases')]
    public function testSandboxNameAddsSuffix(string $name, string $expected): void
    {
        $sandboxName = PageAuditDatabaseHelper::sandboxName($name, '_audit');

        $this->assertSame($expected, $sandboxName);
    }

    public static function provideDatabaseReadsNameCases(): Generator
    {
        yield 'mysql name' => [
            [
                'driver' => 'pdo_mysql',
                'dbname' => 'app_test'
            ],
            'app_test'
        ];
        yield 'mysql without name' => [
            ['driver' => 'pdo_mysql'],
            null
        ];
        yield 'mysql empty name' => [
            [
                'driver' => 'pdo_mysql',
                'dbname' => ''
            ],
            null
        ];
        yield 'mysql non string name' => [
            [
                'driver' => 'pdo_mysql',
                'dbname' => 5
            ],
            null
        ];
        yield 'sqlite path' => [
            [
                'driver' => 'pdo_sqlite',
                'path' => '/var/data/app.db',
                'dbname' => 'ignored'
            ],
            '/var/data/app.db'
        ];
        yield 'sqlite without path' => [
            [
                'driver' => 'pdo_sqlite',
                'dbname' => 'ignored'
            ],
            null
        ];
        yield 'path without driver' => [
            ['path' => '/tmp/app.db'],
            '/tmp/app.db'
        ];
    }

    public static function provideFileDatabaseDetectionCases(): Generator
    {
        yield 'pdo sqlite' => [
            ['driver' => 'pdo_sqlite'],
            true
        ];
        yield 'sqlite3' => [
            ['driver' => 'sqlite3'],
            true
        ];
        yield 'path' => [
            ['path' => '/tmp/app.db'],
            true
        ];
        yield 'mysql' => [
            ['driver' => 'pdo_mysql'],
            false
        ];
        yield 'no driver' => [[], false];
        yield 'non string driver' => [
            ['driver' => 5],
            false
        ];
    }

    public static function provideSandboxNameAddsSuffixCases(): Generator
    {
        yield 'database name' => ['app_test', 'app_test_audit'];
        yield 'file with extension' => ['/var/data/app.db', '/var/data/app_audit.db'];
        yield 'file with two dots' => ['/var/data/app.test.sqlite', '/var/data/app.test_audit.sqlite'];
        yield 'file without extension' => ['/var/data/app', '/var/data/app_audit'];
    }
}
