<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\HttpSupport;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class PageAuditKernelTestCase extends KernelTestCase
{
    use PageAuditFixtureTrait;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->resetEnvironment();
    }
}
