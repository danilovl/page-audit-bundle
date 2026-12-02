<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Isolation;

use Danilovl\PageAuditBundle\Isolation\Integration\PageAuditElasticsearch;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditCollectorFactory;
use Elastica\{
    Client,
    Index
};
use Generator;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PageAuditElasticsearchTest extends TestCase
{
    private const string MAIN_HOST = 'http://es-main:9200';

    #[DataProvider('provideMapsIndexNameCases')]
    public function testMapsIndexName(?string $mode, string $expectedName): void
    {
        $isolation = $mode === null ? [] : ['elasticsearch' => $mode];
        $collector = PageAuditCollectorFactory::active($isolation);
        $client = $this->createMainClient();
        $elasticsearch = new PageAuditElasticsearch($collector, [$client], ['products']);

        $index = $elasticsearch->index('products');

        $this->assertSame($expectedName, $index->getName());
        $this->assertSame($client, $index->getClient());
    }

    public function testInactiveCollectorKeepsName(): void
    {
        $client = $this->createMainClient();
        $elasticsearch = new PageAuditElasticsearch(new PageAuditCollector, [$client], ['products']);

        $index = $elasticsearch->index('products');

        $this->assertSame('products', $index->getName());
    }

    public function testUrlModeUsesOtherClient(): void
    {
        $isolation = [
            'elasticsearch' => 'url',
            'elasticsearch_url' => 'http://es-test:9200'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $client = $this->createMainClient();
        $elasticsearch = new PageAuditElasticsearch($collector, [$client], ['products']);

        $index = $elasticsearch->index('products');

        $this->assertSame('products', $index->getName());
        $indexClient = $index->getClient();
        $this->assertNotSame($client, $indexClient);
        $hosts = $indexClient->getConfig('hosts');
        $this->assertSame(['http://es-test:9200'], $hosts);
    }

    public function testUnknownIndexIsRejected(): void
    {
        $client = $this->createMainClient();
        $elasticsearch = new PageAuditElasticsearch(new PageAuditCollector, [$client], ['products']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Elasticsearch index orders is not registered for the page audit.');

        $elasticsearch->index('orders');
    }

    public function testBuildsNames(): void
    {
        $elasticsearch = new PageAuditElasticsearch(new PageAuditCollector, [], ['products', 'orders']);

        $names = $elasticsearch->names();
        $sourceName = $elasticsearch->sourceName('products', 'test_');
        $sandboxName = $elasticsearch->sandboxName('products');

        $this->assertSame(['products', 'orders'], $names);
        $this->assertSame('test_products', $sourceName);
        $this->assertSame('products_page_audit', $sandboxName);
    }

    public function testListsMissingSources(): void
    {
        $existingClient = $this->clientWithIndex(true);
        $missingClient = $this->clientWithIndex(false);
        $failingIndex = $this->createStub(Index::class);
        $failingIndex->method('exists')->willThrowException(new RuntimeException('Connection refused'));
        $failingClient = $this->createStub(Client::class);
        $failingClient->method('getIndex')->willReturn($failingIndex);
        $clients = [$existingClient, $missingClient, $failingClient];
        $names = ['products', 'orders', 'users'];
        $elasticsearch = new PageAuditElasticsearch(new PageAuditCollector, $clients, $names);

        $missing = $elasticsearch->missingSources('test_');

        $this->assertSame(['test_orders', 'test_users'], $missing);
    }

    public static function provideMapsIndexNameCases(): Generator
    {
        yield 'auto copies' => [null, 'products_page_audit'];
        yield 'copy' => ['copy', 'products_page_audit'];
        yield 'shared' => ['shared', 'products'];
        yield 'url without address' => ['url', 'products'];
        yield 'unknown mode falls back to copy' => ['drop', 'products_page_audit'];
    }

    private function createMainClient(): Client
    {
        $config = [
            'hosts' => [self::MAIN_HOST]
        ];

        return new Client($config);
    }

    private function clientWithIndex(bool $isExisting): Client
    {
        $index = $this->createStub(Index::class);
        $index->method('exists')->willReturn($isExisting);
        $client = $this->createStub(Client::class);
        $client->method('getIndex')->willReturn($index);

        return $client;
    }
}
