<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditSkippedRoute;
use Danilovl\PageAuditBundle\Enum\PageAuditSkipReason;
use PHPUnit\Framework\TestCase;

class PageAuditSkippedRouteTest extends TestCase
{
    public function testGetRouteIsRead(): void
    {
        $route = new PageAuditSkippedRoute(
            route: 'product_list',
            path: '/products',
            reason: PageAuditSkipReason::LIMIT
        );

        $this->assertTrue($route->isRead());
    }

    public function testPostRouteIsNotRead(): void
    {
        $route = new PageAuditSkippedRoute(
            route: 'product_new',
            path: '/products/new',
            reason: PageAuditSkipReason::CSRF,
            method: 'POST'
        );

        $this->assertFalse($route->isRead());
    }
}
