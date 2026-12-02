<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Doctrine;

use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Doctrine\DBAL\Driver\{
    Connection,
    Result,
    Statement
};
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;

final class PageAuditDbalConnection extends AbstractConnectionMiddleware
{
    public function __construct(
        Connection $connection,
        private readonly PageAuditCollector $pageAuditCollector
    ) {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        $statement = parent::prepare($sql);

        return new PageAuditDbalStatement($statement, $this->pageAuditCollector, $sql);
    }

    public function query(string $sql): Result
    {
        if (!$this->pageAuditCollector->isActive()) {
            return parent::query($sql);
        }

        $startedAt = hrtime(true);
        $result = parent::query($sql);
        $this->addQuery($sql, $startedAt);

        return $result;
    }

    public function exec(string $sql): int|string
    {
        if (!$this->pageAuditCollector->isActive()) {
            return parent::exec($sql);
        }

        $startedAt = hrtime(true);
        $result = parent::exec($sql);
        $this->addQuery($sql, $startedAt);

        return $result;
    }

    private function addQuery(string $sql, int $startedAt): void
    {
        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;
        $this->pageAuditCollector->addQuery($sql, $durationMs);
    }
}
