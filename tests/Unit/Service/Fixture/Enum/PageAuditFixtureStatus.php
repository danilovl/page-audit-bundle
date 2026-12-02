<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\Enum;

enum PageAuditFixtureStatus: string
{
    case OPEN = 'open';
    case CLOSED = 'closed';
}
