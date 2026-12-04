<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Sandbox;

use Danilovl\PageAuditBundle\Sandbox\PageAuditSqliteSandboxDriver;
use Doctrine\DBAL\{
    Connection,
    DriverManager
};
use Doctrine\DBAL\Platforms\{
    MySQLPlatform,
    PostgreSQLPlatform,
    SQLitePlatform
};
use Generator;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

class PageAuditSqliteSandboxDriverTest extends KernelTestCase
{
    private string $directory;

    private PageAuditSqliteSandboxDriver $driver;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/page_audit_sqlite_' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->driver = new PageAuditSqliteSandboxDriver;
    }

    protected function tearDown(): void
    {
        $filesystem = new Filesystem;
        $filesystem->remove($this->directory);
        parent::tearDown();
    }

    public function testSupportsOnlySqlite(): void
    {
        $sqlitePlatform = new SQLitePlatform;
        $mySqlPlatform = new MySQLPlatform;
        $postgreSqlPlatform = new PostgreSQLPlatform;

        $this->assertTrue($this->driver->supports($sqlitePlatform));
        $this->assertFalse($this->driver->supports($mySqlPlatform));
        $this->assertFalse($this->driver->supports($postgreSqlPlatform));
    }

    public function testValidNameNeedsDirectory(): void
    {
        $validName = $this->directory . '/app.db';
        $missingDirectoryName = $this->directory . '/missing/app.db';
        $nullByteName = $this->directory . "/app\0.db";

        $this->assertTrue($this->driver->isValidName($validName));
        $this->assertFalse($this->driver->isValidName($missingDirectoryName));
        $this->assertFalse($this->driver->isValidName($nullByteName));
        $this->assertFalse($this->driver->isValidName(''));
    }

    public function testCanCreateInWritableDirectory(): void
    {
        $connection = $this->createDatabase('source.db');
        $sandboxName = $this->directory . '/sandbox.db';
        $missingName = $this->directory . '/missing/sandbox.db';

        $this->assertTrue($this->driver->canCreate($connection, $sandboxName));
        $this->assertFalse($this->driver->canCreate($connection, $missingName));
        $this->assertSame([], $this->driver->listDatabases($connection));
    }

    public function testCopyDuplicatesData(): void
    {
        $connection = $this->createDatabase('source.db');
        $sourceName = $this->directory . '/source.db';
        $sandboxName = $this->directory . '/sandbox.db';

        $this->driver->copy($connection, $sourceName, $sandboxName);
        $sandboxConnection = $this->connect($sandboxName);
        $sandboxConnection->insert('item', ['name' => 'Sandbox']);
        $sandboxCount = $sandboxConnection->fetchOne('SELECT COUNT(*) FROM item');
        $sandboxConnection->close();
        $sourceCount = $connection->fetchOne('SELECT COUNT(*) FROM item');

        $this->assertFileExists($sandboxName);
        $this->assertSame(2, $this->toInt($sandboxCount));
        $this->assertSame(1, $this->toInt($sourceCount));
    }

    public function testCopyReplacesOldSandbox(): void
    {
        $connection = $this->createDatabase('source.db');
        $sourceName = $this->directory . '/source.db';
        $sandboxName = $this->directory . '/sandbox.db';
        $staleJournal = $sandboxName . '-journal';
        file_put_contents($sandboxName, 'stale');
        file_put_contents($staleJournal, 'stale');

        $this->driver->copy($connection, $sourceName, $sandboxName);
        $sandboxConnection = $this->connect($sandboxName);
        $names = $sandboxConnection->fetchFirstColumn('SELECT name FROM item');
        $sandboxConnection->close();

        $this->assertSame(['Source'], $names);
        $this->assertFileDoesNotExist($staleJournal);
    }

    #[DataProvider('provideCopyKeepsSideFilesCases')]
    public function testCopyKeepsSideFiles(string $suffix): void
    {
        $connection = $this->createDatabase('source.db');
        $sourceName = $this->directory . '/source.db';
        $sandboxName = $this->directory . '/sandbox.db';
        $connection->close();
        $sourceSideFile = $sourceName . $suffix;
        file_put_contents($sourceSideFile, 'side');

        $this->driver->copy($connection, $sourceName, $sandboxName);
        $sandboxSideFile = $sandboxName . $suffix;

        $this->assertFileExists($sandboxSideFile);
        $this->assertStringEqualsFile($sandboxSideFile, 'side');
    }

    public function testCopyWithoutSourceFails(): void
    {
        $connection = $this->createDatabase('source.db');
        $missingName = $this->directory . '/missing.db';
        $sandboxName = $this->directory . '/sandbox.db';

        $this->expectException(LogicException::class);

        $this->driver->copy($connection, $missingName, $sandboxName);
    }

    public static function provideCopyKeepsSideFilesCases(): Generator
    {
        yield 'wal' => ['-wal'];
        yield 'shm' => ['-shm'];
        yield 'journal' => ['-journal'];
    }

    private function toInt(mixed $value): int
    {
        if (!is_numeric($value)) {
            throw new RuntimeException('The value is not numeric.');
        }

        return (int) $value;
    }

    private function createDatabase(string $name): Connection
    {
        $path = $this->directory . '/' . $name;
        $connection = $this->connect($path);
        $connection->executeStatement('CREATE TABLE item (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(255) NOT NULL)');
        $connection->insert('item', ['name' => 'Source']);

        return $connection;
    }

    private function connect(string $path): Connection
    {
        $connectionParams = [
            'driver' => 'pdo_sqlite',
            'path' => $path
        ];

        return DriverManager::getConnection($connectionParams);
    }
}
