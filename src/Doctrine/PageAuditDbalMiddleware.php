<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Doctrine;

use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

#[AsMiddleware]
readonly class PageAuditDbalMiddleware implements Middleware
{
    public function __construct(private PageAuditCollector $pageAuditCollector) {}

    public function wrap(Driver $driver): Driver
    {
        return new PageAuditDbalDriver($driver, $this->pageAuditCollector);
    }
}
