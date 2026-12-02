<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation\Integration;

use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Symfony\Component\Mercure\{
    Hub,
    HubInterface,
    ProtocolVersion,
    Update
};
use Symfony\Component\Mercure\Jwt\{
    StaticTokenProvider,
    TokenFactoryInterface
};

readonly class PageAuditMercureHub implements HubInterface
{
    private const string SIMULATED_ID = 'urn:uuid:00000000-0000-0000-0000-000000000000';

    public function __construct(
        protected HubInterface $hub,
        private PageAuditCollector $pageAuditCollector
    ) {}

    public function getPublicUrl(): string
    {
        return $this->hub->getPublicUrl();
    }

    public function getFactory(): ?TokenFactoryInterface
    {
        return $this->hub->getFactory();
    }

    public function publish(Update $update): string
    {
        $isActive = $this->pageAuditCollector->isActive();
        $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::MERCURE);

        if (!$isActive || $mode === PageAuditIsolationKey::MODE_REAL) {
            return $this->hub->publish($update);
        }

        $url = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_MERCURE_URL);
        $isUrl = $mode === PageAuditIsolationKey::MODE_URL && $url !== '';
        if ($isUrl) {
            $jwt = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_MERCURE_JWT);
            $tokenProvider = new StaticTokenProvider($jwt);
            $urlHub = new Hub(url: $url, jwtProvider: $tokenProvider);
            $effect = 'sent to ' . $url;
            $this->pageAuditCollector->addSimulatedEffect('Mercure', $effect);

            return $urlHub->publish($update);
        }

        $topics = $update->getTopics();
        $this->pageAuditCollector->addSimulatedEffect('Mercure', implode(', ', $topics));

        return self::SIMULATED_ID;
    }

    public function getProtocolVersion(): ProtocolVersion
    {
        return $this->hub->getProtocolVersion();
    }

    public function getCookieName(): string
    {
        return $this->hub->getCookieName();
    }
}
