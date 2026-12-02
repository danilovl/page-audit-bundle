<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Sandbox;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(self::TAG)]
interface PageAuditSandboxDriverInterface
{
    public const string TAG = 'page_audit.sandbox_driver';

    public function supports(AbstractPlatform $platform): bool;

    public function isValidName(string $database): bool;

    /**
     * @return list<string>
     */
    public function listDatabases(Connection $connection): array;

    public function canCreate(Connection $connection, string $sandboxDatabase): bool;

    public function copy(
        Connection $connection,
        string $sourceDatabase,
        string $sandboxDatabase
    ): void;
}
