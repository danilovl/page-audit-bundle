<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditConnectionParams,
    PageAuditDatabase,
    PageAuditDatabaseOption,
    PageAuditDatabaseStatus,
    PageAuditDatabaseTarget,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Sandbox\PageAuditSandboxDriverInterface;
use Doctrine\DBAL\{
    Connection,
    DriverManager
};
use LogicException;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Throwable;

class PageAuditSandboxService
{
    private const int ERROR_LENGTH = 300;

    private ?Connection $sandboxConnection = null;

    private ?string $sandboxReference = null;

    /**
     * @param iterable<PageAuditSandboxDriverInterface> $drivers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly PageAuditDatabaseRegistry $pageAuditDatabaseRegistry,
        #[AutowireIterator(PageAuditSandboxDriverInterface::TAG)]
        private readonly iterable $drivers,
        private readonly PageAuditIsolationService $pageAuditIsolationService
    ) {}

    public function create(PageAuditDatabaseTarget $target): void
    {
        $this->closeSandboxConnection();
        $sourceConnection = $this->connect($target->sourceParams);

        try {
            $driver = $this->findDriver($sourceConnection);
            if ($driver === null) {
                throw new LogicException('The database platform is not supported by the page audit.');
            }

            $isSourceValid = $driver->isValidName($target->sourceName);
            $isSandboxValid = $driver->isValidName($target->name);

            if (!$isSourceValid || !$isSandboxValid || $target->name === $target->sourceName) {
                $message = 'Invalid sandbox database "' . $target->name . '".';

                throw new LogicException($message);
            }

            $driver->copy($sourceConnection, $target->sourceName, $target->name);
        } finally {
            $sourceConnection->close();
        }
    }

    /**
     * @return list<PageAuditDatabaseStatus>
     */
    public function statuses(): array
    {
        $statuses = [];
        $databases = $this->pageAuditDatabaseRegistry->all();
        foreach ($databases as $database) {
            $statuses[] = $this->status($database);
        }

        return $statuses;
    }

    /**
     * @param list<PageAuditDatabaseStatus> $statuses
     * @return list<PageAuditDatabaseOption>
     */
    public function existingOptions(array $statuses): array
    {
        $options = [];
        foreach ($statuses as $status) {
            $database = $status->database;
            $name = $database->name;
            $sandboxName = $database->sandboxName;

            if ($database->isExisting) {
                $error = $status->canUseExisting() ? null : ($status->error ?? 'No connection.');
                $options[$name] = new PageAuditDatabaseOption($database->getDatabaseReference(), $name, $error);
            }

            $canUseSandbox = $status->canUseSandbox();
            if ($canUseSandbox) {
                $options[$sandboxName] = new PageAuditDatabaseOption($database->getCopyReference(), $sandboxName);
            }
        }

        $discoveredDatabases = $this->discoverDatabases();
        foreach ($discoveredDatabases as $discoveredDatabase) {
            $reference = PageAuditDatabase::DATABASE_PREFIX . $discoveredDatabase;
            $options[$discoveredDatabase] ??= new PageAuditDatabaseOption($reference, $discoveredDatabase);
        }

        ksort($options);

        return array_values($options);
    }

    /**
     * @return list<string>
     */
    private function discoverDatabases(): array
    {
        $isDiscoveryEnabled = $this->pageAuditDatabaseRegistry->isDiscoveryEnabled();
        if (!$isDiscoveryEnabled) {
            return [];
        }

        try {
            $driver = $this->findDriver($this->connection);
            $databases = $driver === null ? [] : $driver->listDatabases($this->connection);
        } catch (Throwable) {
            return [];
        }

        $allowedDatabases = [];
        foreach ($databases as $database) {
            $reference = PageAuditDatabase::DATABASE_PREFIX . $database;
            $target = $this->pageAuditDatabaseRegistry->resolve($reference);
            if ($target !== null) {
                $allowedDatabases[] = $database;
            }
        }

        return $allowedDatabases;
    }

    public function updatePassword(
        PageAuditRun $run,
        string $table,
        string $column,
        string $idColumn,
        string $id,
        string $hash
    ): void {
        $connection = $this->getConnection($run);
        $quotedTable = $connection->quoteSingleIdentifier($table);
        $quotedColumn = $connection->quoteSingleIdentifier($column);
        $quotedIdColumn = $connection->quoteSingleIdentifier($idColumn);
        $sql = 'UPDATE ' . $quotedTable . ' SET ' . $quotedColumn . ' = ? WHERE ' . $quotedIdColumn . ' = ?';
        $connection->executeStatement($sql, [$hash, $id]);
    }

    public function getConnection(PageAuditRun $run): Connection
    {
        $reference = $run->databaseReference;
        if ($reference === null) {
            return $this->connection;
        }

        if ($this->sandboxConnection !== null && $this->sandboxReference === $reference) {
            return $this->sandboxConnection;
        }

        $target = $this->pageAuditDatabaseRegistry->resolve($reference);
        if ($target === null) {
            $message = 'The audit database "' . $reference . '" is not configured in page_audit.simulation.databases.';

            throw new LogicException($message);
        }

        $this->closeSandboxConnection();
        $this->sandboxConnection = $this->connect($target->params);
        $this->sandboxReference = $reference;

        return $this->sandboxConnection;
    }

    private function status(PageAuditDatabase $database): PageAuditDatabaseStatus
    {
        $reference = $database->isCopySource ? $database->getCopyReference() : $database->getDatabaseReference();
        $target = $this->pageAuditDatabaseRegistry->resolve($reference);
        if ($target === null) {
            return new PageAuditDatabaseStatus(
                database: $database,
                isConnected: false,
                isSupported: false,
                canCreate: false,
                isSandboxConnected: false,
                error: 'The url cannot be parsed or the name does not match page_audit.simulation.database_pattern.'
            );
        }

        $isApplicationDriver = $this->pageAuditDatabaseRegistry->isApplicationDriver($target);
        if (!$isApplicationDriver) {
            return new PageAuditDatabaseStatus(
                database: $database,
                isConnected: false,
                isSupported: false,
                canCreate: false,
                isSandboxConnected: false,
                error: 'The database uses another driver than the application connection, the application cannot be switched to it.'
            );
        }

        $sourceConnection = $this->connect($target->sourceParams);

        try {
            $sourceConnection->executeQuery('SELECT 1');
            $platform = $sourceConnection->getDatabasePlatform();
            $driver = $this->findDriver($sourceConnection);
            $canCreate = $database->isCopySource && $driver !== null && $driver->canCreate($sourceConnection, $target->name);
        } catch (Throwable $exception) {
            return new PageAuditDatabaseStatus(
                database: $database,
                isConnected: false,
                isSupported: false,
                canCreate: false,
                isSandboxConnected: false,
                error: $this->shortError($exception)
            );
        } finally {
            $sourceConnection->close();
        }

        $isSandboxConnected = $database->isCopySource && $this->canConnect($target->params);
        $platformReflection = new ReflectionClass($platform);
        $platformName = $platformReflection->getShortName();
        $error = $driver === null ? 'The platform ' . $platformName . ' is not supported: copying works with MySQL, MariaDB, PostgreSQL and SQLite.' : null;
        $error ??= $database->isCopySource && !$canCreate ? 'The database user has no right to create and drop databases, so a copy cannot be made.' : null;
        $error ??= $this->pageAuditIsolationService->check($database->elasticsearchPrefix);

        return new PageAuditDatabaseStatus(
            database: $database,
            isConnected: true,
            isSupported: $driver !== null,
            canCreate: $canCreate,
            isSandboxConnected: $isSandboxConnected,
            error: $error,
            platform: $platformName
        );
    }

    private function canConnect(PageAuditConnectionParams $params): bool
    {
        $path = $params->params['path'] ?? null;
        $isMissingFile = is_string($path) && $path !== '' && !is_file($path);
        if ($isMissingFile) {
            return false;
        }

        $connection = $this->connect($params);

        try {
            $connection->executeQuery('SELECT 1');
        } catch (Throwable) {
            return false;
        } finally {
            $connection->close();
        }

        return true;
    }

    private function connect(PageAuditConnectionParams $params): Connection
    {
        return DriverManager::getConnection($params->params);
    }

    private function shortError(Throwable $exception): string
    {
        $message = $exception->getMessage();
        $message = preg_replace('~^An exception occurred in the driver: ~', '', $message) ?? $message;

        return mb_substr($message, 0, self::ERROR_LENGTH);
    }

    private function closeSandboxConnection(): void
    {
        $this->sandboxConnection?->close();
        $this->sandboxConnection = null;
        $this->sandboxReference = null;
    }

    private function findDriver(Connection $connection): ?PageAuditSandboxDriverInterface
    {
        $platform = $connection->getDatabasePlatform();
        foreach ($this->drivers as $driver) {
            $isSupported = $driver->supports($platform);
            if ($isSupported) {
                return $driver;
            }
        }

        return null;
    }
}
