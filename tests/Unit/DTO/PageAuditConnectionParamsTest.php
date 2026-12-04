<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\DTO;

use Danilovl\PageAuditBundle\DTO\PageAuditConnectionParams;
use PHPUnit\Framework\TestCase;

class PageAuditConnectionParamsTest extends TestCase
{
    public function testServerDatabase(): void
    {
        $paramsData = [
            'driver' => 'pdo_mysql',
            'host' => 'mysql',
            'dbname' => 'app_test'
        ];
        $params = new PageAuditConnectionParams($paramsData);

        $this->assertSame('pdo_mysql', $params->getDriver());
        $this->assertSame('app_test', $params->getDatabase());
        $this->assertFalse($params->isFileDatabase());
    }

    public function testFileDatabase(): void
    {
        $params = new PageAuditConnectionParams(['driver' => 'pdo_sqlite', 'path' => '/data/app.db']);

        $this->assertSame('/data/app.db', $params->getDatabase());
        $this->assertTrue($params->isFileDatabase());
    }

    public function testMissingDriverAndDatabase(): void
    {
        $params = new PageAuditConnectionParams([]);

        $this->assertNull($params->getDriver());
        $this->assertNull($params->getDatabase());
    }

    public function testWithDatabaseSetsDbname(): void
    {
        $paramsData = [
            'driver' => 'pdo_mysql',
            'host' => 'mysql',
            'dbname' => 'app_test'
        ];
        $params = new PageAuditConnectionParams($paramsData);

        $changed = $params->withDatabase('app_test_page_audit');

        $changedKeys = array_keys($changed->params);

        $this->assertSame(['driver', 'host', 'dbname'], $changedKeys);
        $this->assertSame('app_test_page_audit', $changed->getDatabase());
        $this->assertSame('app_test', $params->getDatabase());
    }

    public function testWithDatabaseSetsPath(): void
    {
        $paramsData = [
            'driver' => 'pdo_sqlite',
            'path' => '/data/app.db',
            'memory' => false
        ];
        $params = new PageAuditConnectionParams($paramsData);

        $changed = $params->withDatabase('/data/app_page_audit.db');

        $this->assertSame(['driver' => 'pdo_sqlite', 'path' => '/data/app_page_audit.db'], $changed->params);
        $this->assertTrue($changed->isFileDatabase());
    }
}
