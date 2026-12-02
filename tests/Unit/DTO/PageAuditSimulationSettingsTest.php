<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditSimulationSettings;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditSimulationSettingsTest extends TestCase
{
    #[DataProvider('provideIsAllowedDatabaseCases')]
    public function testIsAllowedDatabase(
        ?string $pattern,
        string $database,
        bool $expected
    ): void {
        $settings = new PageAuditSimulationSettings(
            databases: [],
            databasePattern: $pattern,
            openApiSources: [],
            guessAttempts: 3,
            fixAttempts: 2,
            skipRoutes: [],
            deleteRoutes: []
        );

        $this->assertSame($expected, $settings->isAllowedDatabase($database));
    }

    public static function provideIsAllowedDatabaseCases(): Generator
    {
        yield 'no pattern' => [null, 'food', true];
        yield 'matches' => ['~test~', 'food_test', true];
        yield 'does not match' => ['~test~', 'food', false];
        yield 'anchored' => ['~^app_~', 'my_app_test', false];
    }
}
