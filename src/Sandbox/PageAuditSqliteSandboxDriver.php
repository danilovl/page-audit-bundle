<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Sandbox;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\{
    AbstractPlatform,
    SQLitePlatform
};
use LogicException;

readonly class PageAuditSqliteSandboxDriver implements PageAuditSandboxDriverInterface
{
    private const array SIDE_FILE_SUFFIXES = ['-wal', '-shm', '-journal'];

    public function supports(AbstractPlatform $platform): bool
    {
        return $platform instanceof SQLitePlatform;
    }

    public function isValidName(string $database): bool
    {
        $directory = dirname($database);

        return $database !== '' && !str_contains($database, "\0") && is_dir($directory);
    }

    public function listDatabases(Connection $connection): array
    {
        return [];
    }

    public function canCreate(Connection $connection, string $sandboxDatabase): bool
    {
        $directory = dirname($sandboxDatabase);
        $isWritableFile = !is_file($sandboxDatabase) || is_writable($sandboxDatabase);

        return is_dir($directory) && is_writable($directory) && $isWritableFile;
    }

    public function copy(
        Connection $connection,
        string $sourceDatabase,
        string $sandboxDatabase
    ): void {
        if (!is_file($sourceDatabase)) {
            $message = 'The SQLite source file "' . $sourceDatabase . '" does not exist.';

            throw new LogicException($message);
        }

        $connection->close();
        $this->remove($sandboxDatabase);
        $isCopied = copy($sourceDatabase, $sandboxDatabase);
        if (!$isCopied) {
            $message = 'Cannot copy "' . $sourceDatabase . '" to "' . $sandboxDatabase . '".';

            throw new LogicException($message);
        }

        foreach (self::SIDE_FILE_SUFFIXES as $suffix) {
            $sourceSideFile = $sourceDatabase . $suffix;
            if (is_file($sourceSideFile)) {
                $sandboxSideFile = $sandboxDatabase . $suffix;
                copy($sourceSideFile, $sandboxSideFile);
            }
        }
    }

    private function remove(string $database): void
    {
        $files = [$database];
        foreach (self::SIDE_FILE_SUFFIXES as $suffix) {
            $files[] = $database . $suffix;
        }

        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}
