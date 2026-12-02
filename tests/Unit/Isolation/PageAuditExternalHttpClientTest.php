<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Isolation;

use Danilovl\PageAuditBundle\HttpClient\PageAuditExternalHttpClient;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditCollectorFactory;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class PageAuditExternalHttpClientTest extends TestCase
{
    private const string URL = 'https://api.example.com/rates?day=1';

    /**
     * @var list<string>
     */
    private array $requestedUrls = [];

    public function testInactiveCollectorPassesRequest(): void
    {
        $client = $this->createClient(new PageAuditCollector);

        $response = $client->request('GET', self::URL);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([self::URL], $this->requestedUrls);
    }

    public function testBlocksRequestByDefault(): void
    {
        $collector = PageAuditCollectorFactory::active();
        $client = $this->createClient($collector);

        try {
            $client->request('POST', self::URL);
            $this->fail('The request was not blocked.');
        } catch (TransportException $exception) {
            $expectedMessage = 'POST ' . self::URL;
            $this->assertStringContainsString($expectedMessage, $exception->getMessage());
        }

        $this->assertSame([], $this->requestedUrls);
        $externalCalls = $collector->finish(null, null)->externalCalls;
        $this->assertSame(['POST ' . self::URL], $externalCalls);
    }

    public function testAllowModeRecordsRequest(): void
    {
        $collector = PageAuditCollectorFactory::active(['http' => 'allow']);
        $client = $this->createClient($collector);

        $client->request('GET', self::URL);

        $this->assertSame([self::URL], $this->requestedUrls);
        $externalCalls = $collector->finish(null, null)->externalCalls;
        $this->assertSame(['GET ' . self::URL], $externalCalls);
    }

    public function testAllowedHostIsNotRecorded(): void
    {
        $isolation = [
            'http' => 'block',
            'http_allow_hosts' => 'mercure, api.example.com'
        ];
        $collector = PageAuditCollectorFactory::active($isolation);
        $client = $this->createClient($collector);

        $client->request('GET', self::URL);

        $this->assertSame([self::URL], $this->requestedUrls);
        $externalCalls = $collector->finish(null, null)->externalCalls;
        $this->assertSame([], $externalCalls);
    }

    #[DataProvider('provideRewritesHostCases')]
    public function testRewritesHost(
        string $rules,
        string $url,
        string $expectedUrl
    ): void
    {
        $collector = PageAuditCollectorFactory::active(['http_rewrite' => $rules]);
        $client = $this->createClient($collector);

        $client->request('GET', $url);

        $this->assertSame([$expectedUrl], $this->requestedUrls);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $expectedEffect = 'HTTP: GET ' . $url . ' → ' . $expectedUrl;
        $this->assertSame([$expectedEffect], $effects);
    }

    public function testOtherHostIsNotRewritten(): void
    {
        $collector = PageAuditCollectorFactory::active(['http_rewrite' => 'other.example.com=mock:8080']);
        $client = $this->createClient($collector);

        $this->expectException(TransportException::class);

        $client->request('GET', self::URL);
    }

    public static function provideRewritesHostCases(): Generator
    {
        yield 'host' => ['api.example.com=mock:8080', self::URL, 'https://mock:8080/rates?day=1'];
        yield 'host with port' => ['api.example.com=mock', 'https://api.example.com:8443/rates', 'https://mock/rates'];
        yield 'second rule' => ['broken, other.example.com=x, api.example.com = mock', self::URL, 'https://mock/rates?day=1'];
    }

    private function createClient(PageAuditCollector $collector): PageAuditExternalHttpClient
    {
        $responseFactory = function (string $method, string $url): MockResponse {
            $this->requestedUrls[] = $url;

            return new MockResponse('{}');
        };
        $innerClient = new MockHttpClient($responseFactory);

        return new PageAuditExternalHttpClient($innerClient, $collector);
    }
}
