<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture;

use Symfony\Component\HttpFoundation\Request;

readonly class PageAuditFixtureUnusedService
{
    public function handle(Request $request): string
    {
        return $request->query->getString('unused');
    }
}
