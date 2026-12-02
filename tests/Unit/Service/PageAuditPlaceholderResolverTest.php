<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Service\{
    PageAuditPlaceholderResolver,
    PageAuditSandboxService
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditServiceRunTrait;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PageAuditPlaceholderResolverTest extends TestCase
{
    use PageAuditServiceRunTrait;

    #[DataProvider('provideIsPlaceholderCases')]
    public function testIsPlaceholder(string $value, bool $expected): void
    {
        $resolver = $this->createResolver();

        $isPlaceholder = $resolver->isPlaceholder($value);

        $this->assertSame($expected, $isPlaceholder);
    }

    public function testPlainValueIsReturned(): void
    {
        $resolver = $this->createResolver();
        $run = $this->createRun();

        $value = $resolver->resolve($run, 'plain {date}');

        $this->assertSame('plain {date}', $value);
    }

    #[DataProvider('provideDatePlaceholderCases')]
    public function testDatePlaceholder(
        string $placeholder,
        string $modifier,
        string $format
    ): void {
        $resolver = $this->createResolver();
        $run = $this->createRun();
        $date = new DateTimeImmutable;
        $expected = $date->modify($modifier)->format($format);

        $value = $resolver->resolve($run, $placeholder);

        $this->assertSame($expected, $value);
    }

    public function testRunValuesAreResolved(): void
    {
        $resolver = $this->createResolver();
        $run = $this->createRun(password: 'secret', userId: '15');

        $password = $resolver->resolve($run, '{password}');
        $userId = $resolver->resolve($run, '{user_id}');

        $this->assertSame('secret', $password);
        $this->assertSame('15', $userId);
    }

    public function testMissingUserIdIsNull(): void
    {
        $resolver = $this->createResolver();
        $run = $this->createRun();

        $userId = $resolver->resolve($run, '{user_id}');

        $this->assertNull($userId);
    }

    public function testSqlUsesSandboxConnection(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())
            ->method('fetchOne')
            ->with('SELECT id FROM product WHERE user_id = 7')
            ->willReturn(42);
        $resolver = $this->createResolver($connection);
        $run = $this->createRun(userId: '7');

        $value = $resolver->resolve($run, '{sql:SELECT id FROM product WHERE user_id = {user_id}}');

        $this->assertSame('42', $value);
    }

    public function testSqlWithoutRowIsNull(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);
        $resolver = $this->createResolver($connection);
        $run = $this->createRun();

        $value = $resolver->resolve($run, '{sql:SELECT id FROM product}');

        $this->assertNull($value);
    }

    public function testSqlErrorIsNull(): void
    {
        $connection = $this->createStub(Connection::class);
        $exception = new RuntimeException('Broken SQL.');
        $connection->method('fetchOne')->willThrowException($exception);
        $resolver = $this->createResolver($connection);
        $run = $this->createRun();

        $value = $resolver->resolve($run, '{sql:SELECT broken}');

        $this->assertNull($value);
    }

    public function testResolveMapReplacesValues(): void
    {
        $resolver = $this->createResolver();
        $run = $this->createRun(password: 'secret');
        $values = [
            'name' => 'Apple',
            'password' => '{password}'
        ];

        $resolved = $resolver->resolveMap($run, $values);

        $this->assertNotNull($resolved);
        $expected = [
            'name' => 'Apple',
            'password' => 'secret'
        ];
        $this->assertSame($expected, $resolved->values);
    }

    public function testResolveMapFailsOnNull(): void
    {
        $resolver = $this->createResolver();
        $run = $this->createRun();
        $values = [
            'name' => 'Apple',
            'owner' => '{user_id}'
        ];

        $resolved = $resolver->resolveMap($run, $values);

        $this->assertNull($resolved);
    }

    public function testResolveJsonConvertsIntegers(): void
    {
        $resolver = $this->createResolver();
        $run = $this->createRun(password: 'secret', userId: '9');
        $json = [
            'owner' => '{user_id}',
            'nested' => [
                'password' => '{password}',
                'count' => 3,
                'text' => '12'
            ]
        ];

        $resolved = $resolver->resolveJson($run, $json);

        $expected = [
            'owner' => 9,
            'nested' => [
                'password' => 'secret',
                'count' => 3,
                'text' => '12'
            ]
        ];
        $this->assertSame($expected, $resolved);
    }

    public static function provideIsPlaceholderCases(): Generator
    {
        yield 'sql' => ['{sql:SELECT 1}', true];
        yield 'date with modifier' => ['{date:+1 day}', true];
        yield 'datetime' => ['{datetime}', true];
        yield 'month' => ['{month}', true];
        yield 'password' => ['{password}', true];
        yield 'user id' => ['{user_id}', true];
        yield 'unknown' => ['{unknown}', false];
        yield 'text around' => ['x{date}', false];
        yield 'plain' => ['date', false];
    }

    public static function provideDatePlaceholderCases(): Generator
    {
        yield 'date' => ['{date}', 'today', 'Y-m-d'];
        yield 'date modifier' => ['{date:+1 day}', '+1 day', 'Y-m-d'];
        yield 'month' => ['{month}', 'today', 'Y-m'];
        yield 'datetime' => ['{datetime:tomorrow}', 'tomorrow', 'Y-m-d\TH:i'];
    }

    private function createResolver(?Connection $connection = null): PageAuditPlaceholderResolver
    {
        $sandboxService = $this->createStub(PageAuditSandboxService::class);

        if ($connection !== null) {
            $sandboxService->method('getConnection')->willReturn($connection);
        }

        return new PageAuditPlaceholderResolver($sandboxService);
    }
}
