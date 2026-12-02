<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditConnectionParams,
    PageAuditDatabase,
    PageAuditDatabaseTarget
};
use Danilovl\PageAuditBundle\Helper\PageAuditDatabaseHelper;
use Doctrine\DBAL\{
    Connection
};
use Doctrine\DBAL\Tools\DsnParser;
use Throwable;

readonly class PageAuditDatabaseRegistry
{
    private const array SCHEME_MAPPING = [
        'mysql' => 'pdo_mysql',
        'mariadb' => 'pdo_mysql',
        'postgres' => 'pdo_pgsql',
        'postgresql' => 'pdo_pgsql',
        'pgsql' => 'pdo_pgsql',
        'sqlite' => 'pdo_sqlite',
        'sqlite3' => 'pdo_sqlite'
    ];

    public function __construct(
        private PageAuditSettings $settings,
        private Connection $connection
    ) {}

    /**
     * @return list<PageAuditDatabase>
     */
    public function all(): array
    {
        $databases = $this->settings->simulation->databases;
        if ($databases !== []) {
            return $databases;
        }

        $connectionParams = $this->connection->getParams();
        $currentDatabase = PageAuditDatabaseHelper::database($connectionParams);
        if ($currentDatabase === null) {
            return [];
        }

        $sandboxName = PageAuditDatabaseHelper::sandboxName($currentDatabase, $this->settings->simulation->sandboxSuffix);
        $database = new PageAuditDatabase(
            key: $currentDatabase,
            name: $currentDatabase,
            url: null,
            isCopySource: true,
            sandboxName: $sandboxName,
            isExisting: false
        );

        return [$database];
    }

    public function find(string $key): ?PageAuditDatabase
    {
        $databases = $this->all();
        foreach ($databases as $database) {
            if ($database->key === $key) {
                return $database;
            }
        }

        return null;
    }

    public function resolve(string $reference): ?PageAuditDatabaseTarget
    {
        $isCopy = str_starts_with($reference, PageAuditDatabase::COPY_PREFIX);
        $isDatabase = str_starts_with($reference, PageAuditDatabase::DATABASE_PREFIX);

        if (!$isCopy && !$isDatabase) {
            return null;
        }

        $prefix = $isCopy ? PageAuditDatabase::COPY_PREFIX : PageAuditDatabase::DATABASE_PREFIX;
        $key = mb_substr($reference, mb_strlen($prefix));
        $simulation = $this->settings->simulation;
        $database = $this->find($key);
        $isAllowedReference = $database !== null && ($isCopy ? $database->isCopySource : $database->isExisting);

        if (!$isCopy && !$isAllowedReference) {
            $database = $this->discoveredDatabase($key);
            $isAllowedReference = $database !== null;
        }

        if ($database === null || !$isAllowedReference) {
            return null;
        }

        $name = $isCopy ? $database->sandboxName : $database->name;
        $isAllowedName = $simulation->isAllowedDatabase($name);
        $sourceParams = $this->params($database, $database->name);

        if (!$isAllowedName || $name === '' || $sourceParams === null) {
            return null;
        }

        $params = $this->params($database, $name);
        if ($params === null) {
            return null;
        }

        return new PageAuditDatabaseTarget(
            reference: $reference,
            name: $name,
            params: $params,
            isCopy: $isCopy,
            sourceName: $database->name,
            sourceParams: $sourceParams,
            elasticsearchPrefix: $database->elasticsearchPrefix
        );
    }

    public function isDiscoveryEnabled(): bool
    {
        $simulation = $this->settings->simulation;

        return $simulation->databasePattern !== null;
    }

    private function discoveredDatabase(string $name): ?PageAuditDatabase
    {
        $simulation = $this->settings->simulation;
        $isAllowed = $simulation->databasePattern !== null && $simulation->isAllowedDatabase($name);

        if (!$isAllowed || $name === '') {
            return null;
        }

        return new PageAuditDatabase(
            key: $name,
            name: $name,
            url: null,
            isCopySource: false,
            sandboxName: $name,
            isExisting: true
        );
    }

    public function isApplicationDriver(PageAuditDatabaseTarget $target): bool
    {
        $applicationParams = $this->connection->getParams();
        $applicationDriver = $applicationParams['driver'] ?? null;
        $targetDriver = $target->params->getDriver();

        return $applicationDriver === null || $targetDriver === null || $applicationDriver === $targetDriver;
    }

    private function params(PageAuditDatabase $database, string $name): ?PageAuditConnectionParams
    {
        try {
            $params = $database->url === null ? $this->applicationParams() : $this->parseUrl($database->url);
        } catch (Throwable) {
            return null;
        }

        return $params->withDatabase($name);
    }

    private function applicationParams(): PageAuditConnectionParams
    {
        $params = $this->connection->getParams();

        return new PageAuditConnectionParams($params);
    }

    private function parseUrl(string $url): PageAuditConnectionParams
    {
        $parser = new DsnParser(self::SCHEME_MAPPING);
        $params = $parser->parse($url);

        return new PageAuditConnectionParams($params);
    }
}
