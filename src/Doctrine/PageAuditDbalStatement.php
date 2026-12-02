<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Doctrine;

use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Doctrine\DBAL\Driver\{
    Result,
    Statement
};
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;

final class PageAuditDbalStatement extends AbstractStatementMiddleware
{
    public function __construct(
        Statement $statement,
        private readonly PageAuditCollector $pageAuditCollector,
        private readonly string $sql
    ) {
        parent::__construct($statement);
    }

    public function execute(): Result
    {
        if (!$this->pageAuditCollector->isActive()) {
            return parent::execute();
        }

        $startedAt = hrtime(true);
        $result = parent::execute();
        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;
        $this->pageAuditCollector->addQuery($this->sql, $durationMs);

        return $result;
    }
}
