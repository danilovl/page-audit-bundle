<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Isolation;

use Aws\{
    MockHandler,
    Result
};
use Aws\S3\S3Client;
use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Danilovl\PageAuditBundle\Isolation\Integration\PageAuditAwsConfigurator;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditCollectorFactory;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class PageAuditAwsConfiguratorTest extends KernelTestCase
{
    private MockHandler $mockHandler;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->mockHandler = new MockHandler;
    }

    public function testSimulatesWrite(): void
    {
        $collector = PageAuditCollectorFactory::active();
        $client = $this->createClient($collector);

        $putArguments = [
            'Bucket' => 'media',
            'Key' => 'photos/1.jpg',
            'Body' => 'image'
        ];
        $result = $client->putObject($putArguments);

        $this->assertSame([], $result->toArray());
        $this->assertCount(1, $this->mockHandler);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame(['AWS PutObject: media/photos/1.jpg (simulate_writes)'], $effects);
    }

    public function testBlocksWrite(): void
    {
        $collector = PageAuditCollectorFactory::active(['aws' => 'block']);
        $client = $this->createClient($collector);

        try {
            $deleteArguments = [
                'Bucket' => 'media',
                'Key' => 'photos/1.jpg'
            ];
            $client->deleteObject($deleteArguments);
            $this->fail('The write was not blocked.');
        } catch (RuntimeException $exception) {
            $this->assertSame('AWS write commands are blocked during the page audit: DeleteObject', $exception->getMessage());
        }

        $this->assertCount(1, $this->mockHandler);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame(['AWS DeleteObject: media/photos/1.jpg (block)'], $effects);
    }

    #[DataProvider('providePassesCommandCases')]
    public function testPassesCommand(
        bool $isActive,
        string $mode,
        string $command
    ): void
    {
        $isolation = ['aws' => $mode];
        $collector = $isActive ? PageAuditCollectorFactory::active($isolation) : new PageAuditCollector;
        $client = $this->createClient($collector);
        $arguments = [
            'Bucket' => 'media',
            'Key' => 'photos/1.jpg'
        ];

        $awsCommand = $client->getCommand($command, $arguments);
        $result = $client->execute($awsCommand);

        $this->assertSame('real', $result['Source']);
        $this->assertCount(0, $this->mockHandler);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame([], $effects);
    }

    public function testRewritesEndpoint(): void
    {
        $isolation = [
            'aws' => 'endpoint',
            'aws_endpoint' => 'http://minio-test:9000'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $client = $this->createClient($collector);

        $putArguments = [
            'Bucket' => 'media',
            'Key' => 'photos/1.jpg',
            'Body' => 'image'
        ];
        $client->putObject($putArguments);

        $lastRequest = $this->mockHandler->getLastRequest();
        $this->assertNotNull($lastRequest);
        $uri = $lastRequest->getUri();
        $this->assertSame('http', $uri->getScheme());
        $this->assertSame('minio-test', $uri->getHost());
        $this->assertSame(9_000, $uri->getPort());
    }

    public function testKeepsEndpointWhenInactive(): void
    {
        $client = $this->createClient(new PageAuditCollector);

        $getArguments = [
            'Bucket' => 'media',
            'Key' => 'photos/1.jpg'
        ];
        $client->getObject($getArguments);

        $lastRequest = $this->mockHandler->getLastRequest();
        $this->assertNotNull($lastRequest);
        $host = $lastRequest->getUri()->getHost();
        $this->assertStringContainsString('amazonaws.com', $host);
    }

    public function testConfiguresClientOnce(): void
    {
        $collector = PageAuditCollectorFactory::active();
        $client = $this->createClient($collector);
        $configurator = $this->createConfigurator($collector);
        $configurator->configure($client);

        $putArguments = [
            'Bucket' => 'media',
            'Key' => 'a.txt',
            'Body' => 'a'
        ];
        $client->putObject($putArguments);

        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertCount(1, $effects);
    }

    public static function providePassesCommandCases(): Generator
    {
        yield 'read command' => [true, 'simulate_writes', 'GetObject'];
        yield 'real mode' => [true, 'real', 'PutObject'];
        yield 'endpoint without address' => [true, 'endpoint', 'PutObject'];
        yield 'inactive collector' => [false, 'block', 'PutObject'];
    }

    private function createClient(PageAuditCollector $collector): S3Client
    {
        $result = new Result(['Source' => 'real']);
        $this->mockHandler->append($result);
        $clientConfig = [
            'region' => 'eu-central-1',
            'version' => 'latest',
            'credentials' => [
                'key' => 'key',
                'secret' => 'secret'
            ],
            'handler' => $this->mockHandler
        ];
        $client = new S3Client($clientConfig);
        $configurator = $this->createConfigurator($collector);
        $configurator->configure($client);

        return $client;
    }

    private function createConfigurator(PageAuditCollector $collector): PageAuditAwsConfigurator
    {
        $settings = static::getContainer()->get(PageAuditSettings::class);
        $this->assertInstanceOf(PageAuditSettings::class, $settings);

        return new PageAuditAwsConfigurator($settings, $collector);
    }
}
