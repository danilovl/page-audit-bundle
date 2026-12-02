<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditClassAliases;
use PHPUnit\Framework\TestCase;

class PageAuditClassAliasesTest extends TestCase
{
    public function testResolvesKnownAlias(): void
    {
        $aliases = new PageAuditClassAliases;
        $aliases->add('Product', 'App\Entity\Product');

        $this->assertSame('App\Entity\Product', $aliases->resolve('Product'));
    }

    public function testUnknownAliasIsReturned(): void
    {
        $aliases = new PageAuditClassAliases;

        $this->assertSame('Shop', $aliases->resolve('Shop'));
    }

    public function testLaterAliasOverrides(): void
    {
        $aliases = new PageAuditClassAliases;
        $aliases->add('Product', 'App\Entity\Product');
        $aliases->add('Product', 'App\Domain\Product');

        $this->assertSame('App\Domain\Product', $aliases->resolve('Product'));
    }
}
