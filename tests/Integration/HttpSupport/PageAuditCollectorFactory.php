<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\HttpSupport;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationModes;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;

class PageAuditCollectorFactory
{
    public const string REQUEST_ID = '0123456789abcdef01234567';

    /**
     * @param array<string, string> $isolation
     */
    public static function active(array $isolation = []): PageAuditCollector
    {
        $collector = new PageAuditCollector;
        $modes = new PageAuditIsolationModes($isolation);
        $collector->start(self::REQUEST_ID, microtime(true), null, null, $modes);

        return $collector;
    }
}
