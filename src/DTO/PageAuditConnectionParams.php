<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

use Danilovl\PageAuditBundle\Helper\PageAuditDatabaseHelper;
use Doctrine\DBAL\DriverManager;
use SensitiveParameter;

/**
 * @phpstan-import-type Params from DriverManager
 */
readonly class PageAuditConnectionParams
{
    private const array REMOVED_KEYS = ['dbname', 'path', 'memory', 'url'];

    /**
     * @param Params $params
     */
    public function __construct(
        #[SensitiveParameter]
        public array $params
    ) {}

    public function getDriver(): ?string
    {
        $driver = $this->params['driver'] ?? null;

        return is_string($driver) ? $driver : null;
    }

    public function getDatabase(): ?string
    {
        return PageAuditDatabaseHelper::database($this->params);
    }

    public function isFileDatabase(): bool
    {
        return PageAuditDatabaseHelper::isFileDatabase($this->params);
    }

    public function withDatabase(string $name): self
    {
        $isFileDatabase = $this->isFileDatabase();
        $params = $this->params;
        foreach (self::REMOVED_KEYS as $key) {
            unset($params[$key]);
        }

        if ($isFileDatabase) {
            $params['path'] = $name;
        } else {
            $params['dbname'] = $name;
        }

        return new self($params);
    }
}
