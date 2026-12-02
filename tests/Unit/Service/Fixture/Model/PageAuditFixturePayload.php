<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\Model;

readonly class PageAuditFixturePayload
{
    public function __construct(
        public string $name = '',
        public ?int $count = null
    ) {}
}
