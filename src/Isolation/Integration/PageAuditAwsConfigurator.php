<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation\Integration;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Aws\{
    AwsClientInterface,
    CommandInterface,
    Middleware,
    Result
};
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use GuzzleHttp\Promise\{
    Create,
    PromiseInterface
};
use Psr\Http\Message\RequestInterface;
use RuntimeException;

readonly class PageAuditAwsConfigurator
{
    private const string MIDDLEWARE_NAME = 'page_audit';

    private const string ENDPOINT_MIDDLEWARE_NAME = 'page_audit_endpoint';

    public function __construct(
        private PageAuditSettings $settings,
        private PageAuditCollector $pageAuditCollector
    ) {}

    public function configure(AwsClientInterface $client): void
    {
        $handlerList = $client->getHandlerList();
        $handlerList->remove(self::MIDDLEWARE_NAME);
        $middleware = $this->middleware(...);
        $handlerList->appendInit($middleware, self::MIDDLEWARE_NAME);
        $handlerList->remove(self::ENDPOINT_MIDDLEWARE_NAME);
        $endpointMiddleware = Middleware::mapRequest($this->rewriteRequest(...));
        $handlerList->appendBuild($endpointMiddleware, self::ENDPOINT_MIDDLEWARE_NAME);
    }

    private function rewriteRequest(RequestInterface $request): RequestInterface
    {
        $isActive = $this->pageAuditCollector->isActive();
        $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::AWS);
        $endpoint = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_AWS_ENDPOINT);
        $isEndpoint = $isActive && $mode === PageAuditIsolationKey::MODE_ENDPOINT && $endpoint !== '';
        if (!$isEndpoint) {
            return $request;
        }

        $scheme = parse_url($endpoint, PHP_URL_SCHEME);
        $host = parse_url($endpoint, PHP_URL_HOST);
        $port = parse_url($endpoint, PHP_URL_PORT);

        if (!is_string($host)) {
            return $request;
        }

        $uri = $request->getUri()
            ->withScheme(is_string($scheme) ? $scheme : 'http')
            ->withHost($host)
            ->withPort(is_int($port) ? $port : null);

        return $request->withUri($uri);
    }

    private function middleware(callable $handler): callable
    {
        return function (
            CommandInterface $command,
            ?RequestInterface $request = null
        ) use ($handler): PromiseInterface {
            $name = $command->getName();
            $isWrite = preg_match($this->settings->heuristics->awsWriteCommandPattern, $name) === 1;
            $isActive = $this->pageAuditCollector->isActive();
            $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::AWS);
            $isPassed = in_array($mode, [PageAuditIsolationKey::MODE_REAL, PageAuditIsolationKey::MODE_ENDPOINT], true);

            if (!$isWrite || !$isActive || $isPassed) {
                /** @var PromiseInterface $promise */
                $promise = $handler($command, $request);

                return $promise;
            }

            $bucket = $command['Bucket'] ?? '';
            $key = $command['Key'] ?? '';
            $targetParts = [is_string($bucket) ? $bucket : '', is_string($key) ? $key : ''];
            $targetParts = array_filter($targetParts);
            $target = implode('/', $targetParts);
            $effectType = 'AWS ' . $name;
            $effect = $target . ' (' . $mode . ')';
            $this->pageAuditCollector->addSimulatedEffect($effectType, $effect);

            if ($mode === PageAuditIsolationKey::MODE_BLOCK) {
                $message = 'AWS write commands are blocked during the page audit: ' . $name;

                throw new RuntimeException($message);
            }

            $result = new Result([]);

            return Create::promiseFor($result);
        };
    }
}
