<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\Helper\PageAuditSqlHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditSqlHelperTest extends TestCase
{
    #[DataProvider('provideNormalizeReplacesValuesCases')]
    public function testNormalizeReplacesValues(string $sql, string $expected): void
    {
        $normalized = PageAuditSqlHelper::normalize($sql);

        $this->assertSame($expected, $normalized);
    }

    public function testHighlightMarksTokens(): void
    {
        $sql = "SELECT u.id, COUNT(*) AS c, my_fn(x) FROM `user` AS u WHERE u.name = 'a<b' AND u.id IN (?) LIMIT 10";

        $html = PageAuditSqlHelper::highlight($sql);

        $this->assertStringContainsString('<span class="pa-sql-keyword">SELECT</span> u.id', $html);
        $this->assertStringContainsString('<span class="pa-sql-keyword">COUNT</span>(*)', $html);
        $this->assertStringContainsString('<span class="pa-sql-function">my_fn</span>(x)', $html);
        $this->assertStringContainsString('<span class="pa-sql-name">`user`</span>', $html);
        $this->assertStringContainsString('<span class="pa-sql-string">&#039;a&lt;b&#039;</span>', $html);
        $this->assertStringContainsString('(<span class="pa-sql-param">?</span>)', $html);
        $this->assertStringContainsString('<span class="pa-sql-number">10</span>', $html);
        $this->assertStringNotContainsString('a<b', $html);
    }

    public function testHighlightBreaksClauses(): void
    {
        $sql = 'SELECT a FROM t LEFT JOIN s ON s.id = t.id WHERE a = 1 ORDER BY a';

        $html = PageAuditSqlHelper::highlight($sql);
        $lines = explode("\n", $html);

        $this->assertCount(5, $lines);
        $this->assertStringStartsWith('<span class="pa-sql-keyword">FROM</span>', $lines[1]);
        $this->assertStringStartsWith('<span class="pa-sql-keyword">LEFT</span> <span class="pa-sql-keyword">JOIN</span>', $lines[2]);
        $this->assertStringStartsWith('<span class="pa-sql-keyword">WHERE</span>', $lines[3]);
        $this->assertStringStartsWith('<span class="pa-sql-keyword">ORDER</span>', $lines[4]);
    }

    public function testHighlightKeepsIdentifiersPlain(): void
    {
        $html = PageAuditSqlHelper::highlight('SELECT order_id, t1 FROM orders');

        $this->assertStringContainsString('order_id, t1', $html);
        $this->assertStringContainsString("\n<span class=\"pa-sql-keyword\">FROM</span> orders", $html);
    }

    public function testHighlightIsCaseInsensitive(): void
    {
        $html = PageAuditSqlHelper::highlight('select 1');

        $this->assertSame('<span class="pa-sql-keyword">select</span> <span class="pa-sql-number">1</span>', $html);
    }

    #[DataProvider('provideWriteStatementCases')]
    public function testWriteStatement(string $sql, ?string $expected): void
    {
        $statement = PageAuditSqlHelper::writeStatement($sql, '~^sessions$~');

        $this->assertSame($expected, $statement);
    }

    #[DataProvider('provideTableNameCases')]
    public function testTableName(string $sql, ?string $expected): void
    {
        $table = PageAuditSqlHelper::table($sql);

        $this->assertSame($expected, $table);
    }

    public static function provideWriteStatementCases(): Generator
    {
        yield 'insert' => ['INSERT INTO product (name) VALUES (?)', 'INSERT INTO product'];
        yield 'insert ignore' => ['insert  ignore into `log` VALUES (?)', 'INSERT IGNORE INTO log'];
        yield 'update' => ['UPDATE product SET name = ?', 'UPDATE product'];
        yield 'delete' => ['DELETE FROM "cart" WHERE id = ?', 'DELETE FROM cart'];
        yield 'replace' => ['REPLACE INTO stat VALUES (?)', 'REPLACE INTO stat'];
        yield 'ignored table' => ['INSERT INTO sessions VALUES (?)', null];
        yield 'select' => ['SELECT * FROM product', null];
        yield 'select for update' => ['SELECT * FROM product FOR UPDATE', null];
        yield 'schema quoted' => ['INSERT INTO `shop`.`product` (name) VALUES (?)', 'INSERT INTO product'];
        yield 'schema ignored table' => ['DELETE FROM `app`.`sessions` WHERE id = ?', null];
        yield 'leading comment' => ["/* request 5 */ UPDATE product SET name = ?", 'UPDATE product'];
        yield 'line comment' => ["-- cleanup\nDELETE FROM cart", 'DELETE FROM cart'];
        yield 'with update' => ['WITH old AS (SELECT id FROM cart) DELETE FROM cart WHERE id IN (SELECT id FROM old)', 'DELETE FROM cart'];
        yield 'with select' => ['WITH old AS (SELECT id FROM cart) SELECT * FROM old', null];
    }

    public static function provideTableNameCases(): Generator
    {
        yield 'select' => ['SELECT p.id FROM product p WHERE p.id = ?', 'product'];
        yield 'quoted' => ['SELECT * FROM `order_list` AS o', 'order_list'];
        yield 'update' => ['UPDATE wallet SET balance = ?', 'wallet'];
        yield 'none' => ['SELECT 1', null];
        yield 'schema quoted' => ['SELECT * FROM `shop`.`product`', 'product'];
        yield 'insert select' => ['INSERT INTO archive SELECT * FROM product', 'archive'];
    }

    public static function provideNormalizeReplacesValuesCases(): Generator
    {
        yield 'numbers' => ['SELECT * FROM t WHERE id = 5 AND price > 1.25', 'SELECT * FROM t WHERE id = ? AND price > ?'];
        yield 'single quoted' => ["SELECT * FROM t WHERE name = 'John'", 'SELECT * FROM t WHERE name = ?'];
        yield 'escaped quote' => ["SELECT * FROM t WHERE name = 'it\\'s'", 'SELECT * FROM t WHERE name = ?'];
        yield 'double quoted' => ['SELECT * FROM t WHERE name = "John"', 'SELECT * FROM t WHERE name = ?'];
        yield 'in list' => ['SELECT * FROM t WHERE id IN (1, 2, 3)', 'SELECT * FROM t WHERE id IN (?)'];
        yield 'placeholder list' => ['SELECT * FROM t WHERE id IN ( ? , ? )', 'SELECT * FROM t WHERE id IN (?)'];
        yield 'single in value' => ['SELECT * FROM t WHERE id IN (7)', 'SELECT * FROM t WHERE id IN (?)'];
        yield 'whitespace' => ["  SELECT *\n\tFROM t  ", 'SELECT * FROM t'];
        yield 'identifier digits' => ['SELECT t1.a2 FROM table_3 AS t1', 'SELECT t1.a2 FROM table_3 AS t1'];
    }
}
