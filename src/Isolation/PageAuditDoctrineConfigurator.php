<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation;

use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Doctrine\ORM\Configuration;
use Symfony\Component\Cache\Adapter\{
    AdapterInterface,
    ArrayAdapter,
    RedisAdapter
};
use Throwable;

readonly class PageAuditDoctrineConfigurator
{
    private const string CACHE_NAMESPACE = 'page_audit';

    public function __construct(private PageAuditCollector $pageAuditCollector) {}

    public function configure(Configuration $configuration): void
    {
        $isActive = $this->pageAuditCollector->isActive();
        $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::DOCTRINE_CACHE);

        if (!$isActive || $mode === PageAuditIsolationKey::MODE_SHARED) {
            return;
        }

        $configuration->setSecondLevelCacheEnabled(false);
        $dsn = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_DOCTRINE_CACHE_DSN);
        $isDsn = $mode === PageAuditIsolationKey::MODE_DSN && $dsn !== '';
        $resultCache = $isDsn ? $this->dsnCache($dsn) : new ArrayAdapter;
        $configuration->setResultCache($resultCache);
    }

    private function dsnCache(string $dsn): AdapterInterface
    {
        try {
            $connection = RedisAdapter::createConnection($dsn);

            return new RedisAdapter($connection, self::CACHE_NAMESPACE);
        } catch (Throwable) {
            return new ArrayAdapter;
        }
    }
}
