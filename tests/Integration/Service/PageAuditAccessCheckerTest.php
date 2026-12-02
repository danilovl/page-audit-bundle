<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditQueueItem;
use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Service\PageAuditAccessChecker;
use Danilovl\PageAuditBundle\Tests\Integration\Support\PageAuditKernelTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class PageAuditAccessCheckerTest extends PageAuditKernelTestCase
{
    private PageAuditAccessChecker $accessChecker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accessChecker = $this->service(PageAuditAccessChecker::class);
    }

    /**
     * @param list<string> $userRoles
     * @param list<string> $expectedRoles
     */
    #[DataProvider('provideRequiredRolesForPathCases')]
    public function testRequiredRolesForPath(
        array $userRoles,
        string $path,
        array $expectedRoles
    ): void {
        $run = $this->createRun();
        $run->userRoles = $userRoles;

        $roles = $this->accessChecker->requiredRolesForPath($run, $path, 'GET');

        $this->assertSame($expectedRoles, $roles);
    }

    public function testRequiredRolesOfQueueItem(): void
    {
        $run = $this->createRun();
        $run->userRoles = ['ROLE_USER'];
        $item = new PageAuditQueueItem(
            url: '/page-audit/',
            route: 'page_audit_list',
            type: PageAuditPageType::PAGE,
            source: PageAuditUrlSource::ROUTE
        );

        $roles = $this->accessChecker->requiredRoles($run, $item);

        $this->assertSame(['ROLE_ADMIN'], $roles);
    }

    public static function provideRequiredRolesForPathCases(): Generator
    {
        yield 'unknown user roles' => [
            [],
            '/page-audit/',
            []
        ];
        yield 'missing admin role' => [
            ['ROLE_USER'],
            '/page-audit/',
            ['ROLE_ADMIN']
        ];
        yield 'placeholder path' => [
            ['ROLE_USER'],
            '/page-audit/{id}/show',
            ['ROLE_ADMIN']
        ];
        yield 'granted admin role' => [
            ['ROLE_USER', 'ROLE_ADMIN'],
            '/page-audit/',
            []
        ];
        yield 'service role is not reported' => [
            ['ROLE_EDITOR'],
            '/products/',
            []
        ];
        yield 'public page' => [
            ['ROLE_USER'],
            '/login',
            []
        ];
    }
}
