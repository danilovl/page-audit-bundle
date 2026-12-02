<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Sandbox;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\{
    AbstractMySQLPlatform,
    AbstractPlatform
};

readonly class PageAuditMySqlSandboxDriver implements PageAuditSandboxDriverInterface
{
    private const string NAME_PATTERN = '~^[a-zA-Z0-9_]+$~';

    private const array SYSTEM_DATABASES = ['information_schema', 'mysql', 'performance_schema', 'sys'];

    public function supports(AbstractPlatform $platform): bool
    {
        return $platform instanceof AbstractMySQLPlatform;
    }

    public function isValidName(string $database): bool
    {
        return preg_match(self::NAME_PATTERN, $database) === 1;
    }

    public function listDatabases(Connection $connection): array
    {
        $databases = $connection->fetchFirstColumn('SELECT schema_name FROM information_schema.schemata ORDER BY schema_name');
        $names = array_filter($databases, is_string(...));
        $names = array_diff($names, self::SYSTEM_DATABASES);

        return array_values($names);
    }

    public function canCreate(Connection $connection, string $sandboxDatabase): bool
    {
        $grants = $connection->fetchFirstColumn('SHOW GRANTS FOR CURRENT_USER()');
        foreach ($grants as $grant) {
            $isGlobal = is_string($grant) && preg_match('~ ON \*\.\* TO ~', $grant) === 1;
            $isAll = $isGlobal && str_contains($grant, 'ALL PRIVILEGES');
            $canCreateAndDrop = $isGlobal && preg_match('~\bCREATE\b~', $grant) === 1 && preg_match('~\bDROP\b~', $grant) === 1;

            if ($isAll || $canCreateAndDrop) {
                return true;
            }
        }

        return false;
    }

    public function copy(
        Connection $connection,
        string $sourceDatabase,
        string $sandboxDatabase
    ): void {
        $quotedSandbox = $connection->quoteSingleIdentifier($sandboxDatabase);
        $quotedSource = $connection->quoteSingleIdentifier($sourceDatabase);
        $dropSql = 'DROP DATABASE IF EXISTS ' . $quotedSandbox;
        $connection->executeStatement($dropSql);
        $createSql = 'CREATE DATABASE ' . $quotedSandbox . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $connection->executeStatement($createSql);

        $tables = $connection->fetchFirstColumn(
            'SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = ? ORDER BY table_name',
            [$sourceDatabase, 'BASE TABLE']
        );

        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($tables as $table) {
                if (is_string($table)) {
                    $this->copyTable($connection, $table, $quotedSource, $quotedSandbox);
                }
            }
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    private function copyTable(
        Connection $connection,
        string $table,
        string $quotedSource,
        string $quotedSandbox
    ): void {
        $quotedTable = $connection->quoteSingleIdentifier($table);
        $showSql = 'SHOW CREATE TABLE ' . $quotedSource . '.' . $quotedTable;
        $row = $connection->fetchNumeric($showSql);
        $createTableSql = $row === false ? null : ($row[1] ?? null);
        if (!is_string($createTableSql)) {
            return;
        }

        $sandboxPrefix = 'CREATE TABLE ' . $quotedSandbox . '.';
        $createTableSql = preg_replace('~^CREATE TABLE ~', $sandboxPrefix, $createTableSql) ?? $createTableSql;
        $connection->executeStatement($createTableSql);

        $insertSql = 'INSERT INTO ' . $quotedSandbox . '.' . $quotedTable . ' SELECT * FROM ' . $quotedSource . '.' . $quotedTable;
        $connection->executeStatement($insertSql);

        $analyzeSql = 'ANALYZE TABLE ' . $quotedSandbox . '.' . $quotedTable;
        $connection->fetchAllAssociative($analyzeSql);
    }
}
