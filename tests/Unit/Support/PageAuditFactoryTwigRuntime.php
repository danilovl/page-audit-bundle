<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

class PageAuditFactoryTwigRuntime
{
    public function encode(int $id): string
    {
        return 'runtime-' . $id;
    }
}
