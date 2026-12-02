<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Sandbox;

use Doctrine\DBAL\{
    Connection,
    DriverManager
};
use Doctrine\DBAL\Platforms\{
    AbstractPlatform,
    PostgreSQLPlatform
};
use LogicException;
use Throwable;

readonly class PageAuditPostgreSqlSandboxDriver implements PageAuditSandboxDriverInterface
{
    private const string NAME_PATTERN = '~^[a-zA-Z0-9_]+$~';

    private const string MAINTENANCE_DATABASE = 'postgres';

    public function supports(AbstractPlatform $platform): bool
    {
        return $platform instanceof PostgreSQLPlatform;
    }

    public function isValidName(string $database): bool
    {
        return preg_match(self::NAME_PATTERN, $database) === 1;
    }

    public function listDatabases(Connection $connection): array
    {
        $databases = $connection->fetchFirstColumn('SELECT datname FROM pg_database WHERE datistemplate = false AND datname <> ? ORDER BY datname', [self::MAINTENANCE_DATABASE]);
        $names = array_filter($databases, is_string(...));

        return array_values($names);
    }

    public function canCreate(Connection $connection, string $sandboxDatabase): bool
    {
        $canCreate = $connection->fetchOne('SELECT rolcreatedb OR rolsuper FROM pg_roles WHERE rolname = current_user');

        return $canCreate === true || $canCreate === 't' || $canCreate === 1 || $canCreate === '1';
    }

    public function copy(
        Connection $connection,
        string $sourceDatabase,
        string $sandboxDatabase
    ): void {
        $connection->close();
        $params = $connection->getParams();
        $params['dbname'] = self::MAINTENANCE_DATABASE;
        $maintenanceConnection = DriverManager::getConnection($params);
        $quotedSandbox = $maintenanceConnection->quoteSingleIdentifier($sandboxDatabase);
        $quotedSource = $maintenanceConnection->quoteSingleIdentifier($sourceDatabase);

        $dropSql = 'DROP DATABASE IF EXISTS ' . $quotedSandbox . ' WITH (FORCE)';
        $createSql = 'CREATE DATABASE ' . $quotedSandbox . ' TEMPLATE ' . $quotedSource;

        try {
            $maintenanceConnection->executeStatement($dropSql);
            $maintenanceConnection->executeStatement($createSql);
        } catch (Throwable $exception) {
            $message = 'PostgreSQL copies a database only when nobody is connected to the source database "' . $sourceDatabase . '": ' . $exception->getMessage();

            throw new LogicException($message, 0, $exception);
        } finally {
            $maintenanceConnection->close();
        }
    }
}
