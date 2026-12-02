<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Isolation;

use Danilovl\PageAuditBundle\Isolation\Integration\{
    PageAuditMercureHub,
    PageAuditMercureRemoteHub
};
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditCollectorFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mercure\{
    Hub,
    MockHub,
    ProtocolVersion,
    Update
};
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;

class PageAuditMercureHubTest extends TestCase
{
    private const string HUB_URL = 'http://mercure/.well-known/mercure';

    /**
     * @var list<Update>
     */
    private array $published = [];

    public function testInactiveCollectorPublishes(): void
    {
        $hub = new PageAuditMercureHub($this->createInnerHub(), new PageAuditCollector);
        $update = new Update('topic-a', 'data');

        $id = $hub->publish($update);

        $this->assertSame('urn:uuid:published', $id);
        $this->assertSame([$update], $this->published);
    }

    public function testRealModePublishes(): void
    {
        $collector = PageAuditCollectorFactory::active(['mercure' => 'real']);
        $hub = new PageAuditMercureHub($this->createInnerHub(), $collector);
        $update = new Update('topic-a', 'data');

        $hub->publish($update);

        $this->assertCount(1, $this->published);
    }

    public function testRecordsUpdate(): void
    {
        $collector = PageAuditCollectorFactory::active();
        $hub = new PageAuditMercureHub($this->createInnerHub(), $collector);
        $update = new Update(['topic-a', 'topic-b'], 'data');

        $id = $hub->publish($update);

        $this->assertSame('urn:uuid:00000000-0000-0000-0000-000000000000', $id);
        $this->assertSame([], $this->published);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame(['Mercure: topic-a, topic-b'], $effects);
    }

    public function testUrlModeWithoutAddressRecords(): void
    {
        $collector = PageAuditCollectorFactory::active(['mercure' => 'url']);
        $hub = new PageAuditMercureHub($this->createInnerHub(), $collector);
        $update = new Update('topic-a', 'data');

        $hub->publish($update);

        $this->assertSame([], $this->published);
        $effects = $collector->finish(null, null)->simulatedEffects;
        $this->assertSame(['Mercure: topic-a'], $effects);
    }

    public function testDelegatesHubSettings(): void
    {
        $innerHub = $this->createInnerHub();
        $hub = new PageAuditMercureHub($innerHub, new PageAuditCollector);

        $publicUrl = $hub->getPublicUrl();
        $protocolVersion = $hub->getProtocolVersion();
        $cookieName = $hub->getCookieName();
        $factory = $hub->getFactory();

        $this->assertSame('http://public/.well-known/mercure', $publicUrl);
        $this->assertSame(ProtocolVersion::V1, $protocolVersion);
        $this->assertSame($innerHub->getCookieName(), $cookieName);
        $this->assertNull($factory);
    }

    public function testRemoteHubUsesRemoteUrl(): void
    {
        $tokenProvider = new StaticTokenProvider('jwt');
        $innerHub = new Hub(url: self::HUB_URL, jwtProvider: $tokenProvider);
        $hub = new PageAuditMercureRemoteHub($innerHub, new PageAuditCollector);

        $url = $hub->getUrl();

        $this->assertSame(self::HUB_URL, $url);
    }

    public function testRemoteHubFallsBackToPublicUrl(): void
    {
        $hub = new PageAuditMercureRemoteHub($this->createInnerHub(), new PageAuditCollector);

        $url = $hub->getUrl();

        $this->assertSame('http://public/.well-known/mercure', $url);
    }

    private function createInnerHub(): MockHub
    {
        $tokenProvider = new StaticTokenProvider('jwt');
        $publisher = function (Update $update): string {
            $this->published[] = $update;

            return 'urn:uuid:published';
        };

        return new MockHub(
            url: self::HUB_URL,
            jwtProvider: $tokenProvider,
            publisher: $publisher,
            publicUrl: 'http://public/.well-known/mercure'
        );
    }
}
