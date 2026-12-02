<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\Model;

use Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\Enum\PageAuditFixtureStatus;

readonly class PageAuditFixtureFilter
{
    public function __construct(
        public ?string $search = null,
        public int $limit = 20,
        public PageAuditFixtureStatus $status = PageAuditFixtureStatus::OPEN
    ) {}
}
