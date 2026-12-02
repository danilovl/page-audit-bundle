<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture;

use Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\Enum\PageAuditFixtureStatus;
use Symfony\Component\HttpFoundation\Request;

readonly class PageAuditFixtureListService
{
    public function handle(Request $request): string
    {
        $page = $request->query->getInt('offset');
        $mode = $request->query->getEnum('mode', PageAuditFixtureStatus::class);

        return $page . ($mode->value ?? '');
    }
}
