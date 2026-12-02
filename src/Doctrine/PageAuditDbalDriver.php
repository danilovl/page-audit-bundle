<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Doctrine;

use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use SensitiveParameter;

final class PageAuditDbalDriver extends AbstractDriverMiddleware
{
    private const array CONNECTION_KEYS = ['host', 'port', 'unix_socket', 'user', 'password', 'dbname', 'path'];

    public function __construct(
        Driver $driver,
        private readonly PageAuditCollector $pageAuditCollector
    ) {
        parent::__construct($driver);
    }

    public function connect(#[SensitiveParameter] array $params): Connection
    {
        $sandboxParams = $this->pageAuditCollector->getSandboxParams();
        if ($sandboxParams !== null) {
            foreach (self::CONNECTION_KEYS as $key) {
                unset($params[$key]);
                $value = $sandboxParams->params[$key] ?? null;
                if ($value !== null) {
                    $params[$key] = $value;
                }
            }

            unset($params['memory']);
        }

        $connection = parent::connect($params);

        return new PageAuditDbalConnection($connection, $this->pageAuditCollector);
    }
}
