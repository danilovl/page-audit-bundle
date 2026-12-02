<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditHeuristics,
    PageAuditValueHeuristics
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class PageAuditHeuristicsTest extends TestCase
{
    /**
     * @param list<string> $prefixes
     */
    #[DataProvider('provideIsApiPathCases')]
    public function testIsApiPath(
        array $prefixes,
        string $path,
        bool $expected
    ): void {
        $heuristics = $this->createHeuristics($prefixes);

        $this->assertSame($expected, $heuristics->isApiPath($path));
    }

    public static function provideIsApiPathCases(): Generator
    {
        yield 'api prefix' => [
            ['/api/'],
            '/api/products',
            true
        ];
        yield 'second prefix' => [
            ['/api/', '/json/'],
            '/json/products',
            true
        ];
        yield 'not api' => [
            ['/api/'],
            '/products',
            false
        ];
        yield 'prefix inside path' => [
            ['/api/'],
            '/admin/api/products',
            false
        ];
        yield 'no prefixes' => [
            [],
            '/api/products',
            false
        ];
    }

    /**
     * @param list<string> $prefixes
     */
    private function createHeuristics(array $prefixes): PageAuditHeuristics
    {
        $values = new ReflectionClass(PageAuditValueHeuristics::class)->newInstanceWithoutConstructor();

        return new PageAuditHeuristics(
            apiPathPrefixes: $prefixes,
            parallelOptions: [],
            ownerAssociations: [],
            csrfHeaders: [],
            userIdentifierFields: [],
            userRoleFields: [],
            userEnabledFields: [],
            userPasswordFields: [],
            serviceRoles: [],
            rolePattern: '',
            openApiRouteNames: [],
            openApiPathPattern: '',
            ajaxRouteNamePattern: '',
            ajaxPathPattern: '',
            routeIgnoredTokens: [],
            routeActionTokens: [],
            htmlFormErrorPattern: '',
            htmlFormErrorMessagePattern: '',
            twigEncoderPattern: '',
            awsWriteCommandPattern: '',
            readWriteIgnoreTablePattern: '',
            workerTransports: [],
            workerTransportExcludePattern: '',
            queryRetryStatuses: [],
            recordRetryStatuses: [],
            values: $values
        );
    }
}
