<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\HttpClient;

use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\{
    HttpClientInterface,
    ResponseInterface
};

class PageAuditExternalHttpClient implements HttpClientInterface
{
    use DecoratorTrait;

    public function __construct(
        HttpClientInterface $client,
        private readonly PageAuditCollector $pageAuditCollector
    ) {
        $this->client = $client;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function request(
        string $method,
        string $url,
        array $options = []
    ): ResponseInterface {
        $isAudited = $this->pageAuditCollector->isActive();
        if (!$isAudited) {
            return $this->client->request($method, $url, $options);
        }

        $rewrittenUrl = $this->rewriteUrl($url);
        if ($rewrittenUrl !== null) {
            $effect = $method . ' ' . $url . ' → ' . $rewrittenUrl;
            $this->pageAuditCollector->addSimulatedEffect('HTTP', $effect);

            return $this->client->request($method, $rewrittenUrl, $options);
        }

        $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::HTTP);
        $allowedHosts = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_HTTP_ALLOW_HOSTS);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $hostList = explode(',', $allowedHosts);
        $hostList = array_map(trim(...), $hostList);
        $isAllowedHost = $host !== '' && in_array($host, $hostList, true);
        if ($isAllowedHost) {
            return $this->client->request($method, $url, $options);
        }

        $this->pageAuditCollector->addExternalCall($method, $url);
        $isBlocked = $mode === PageAuditIsolationKey::MODE_BLOCK;
        if ($isBlocked) {
            $message = 'External HTTP requests are blocked during the page audit: ' . $method . ' ' . $url;

            throw new TransportException($message);
        }

        return $this->client->request($method, $url, $options);
    }

    private function rewriteUrl(string $url): ?string
    {
        $rules = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_HTTP_REWRITE);
        $host = parse_url($url, PHP_URL_HOST);

        if ($rules === '' || !is_string($host)) {
            return null;
        }

        $pairs = explode(',', $rules);
        foreach ($pairs as $pair) {
            $parts = explode('=', $pair, 2);
            $from = mb_trim($parts[0]);
            $to = mb_trim($parts[1] ?? '');

            if ($from === '' || $to === '' || $from !== $host) {
                continue;
            }

            $port = parse_url($url, PHP_URL_PORT);
            $hostWithPort = is_int($port) ? $host . ':' . $port : $host;
            $position = mb_strpos($url, $hostWithPort);
            if ($position === false) {
                continue;
            }

            return mb_substr($url, 0, $position) . $to . mb_substr($url, $position + mb_strlen($hostWithPort));
        }

        return null;
    }
}
