<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditHttpRequest,
    PageAuditResponse
};
use Danilovl\PageAuditBundle\Helper\PageAuditResponseHelper;
use Symfony\Contracts\HttpClient\{
    HttpClientInterface,
    ResponseInterface
};
use Throwable;

readonly class PageAuditHttpExecutor
{
    public function __construct(private HttpClientInterface $httpClient) {}

    /**
     * @param list<PageAuditHttpRequest> $requests
     * @return array<string, PageAuditResponse>
     */
    public function execute(
        array $requests,
        int $timeout,
        int $concurrency
    ): array {
        $results = [];
        $chunks = array_chunk($requests, max($concurrency, 1));
        foreach ($chunks as $chunk) {
            $pending = [];
            foreach ($chunk as $request) {
                $requestId = $request->id;
                $pending[$requestId] = $this->start($request, $timeout);
            }

            foreach ($chunk as $request) {
                $requestId = $request->id;
                $response = $pending[$requestId];
                $results[$requestId] = $response instanceof ResponseInterface
                    ? $this->collect($request, $response)
                    : PageAuditResponseHelper::failed($response);
            }
        }

        return $results;
    }

    private function start(PageAuditHttpRequest $request, int $timeout): ResponseInterface|string
    {
        $options = [
            'headers' => $request->headers,
            'max_redirects' => 0,
            'timeout' => $timeout,
            'max_duration' => $timeout
        ];

        if ($request->body !== null) {
            $options['body'] = $request->body;
        }

        try {
            return $this->httpClient->request($request->method, $request->url, $options);
        } catch (Throwable $exception) {
            return $exception->getMessage();
        }
    }

    private function collect(PageAuditHttpRequest $request, ResponseInterface $response): PageAuditResponse
    {
        try {
            $statusCode = $response->getStatusCode();
            $body = $response->getContent(false);
            $headers = $response->getHeaders(false);
        } catch (Throwable $exception) {
            return PageAuditResponseHelper::failed($exception->getMessage());
        }

        $totalTime = $response->getInfo('total_time');
        $startTransferTime = $response->getInfo('starttransfer_time');

        return PageAuditResponseHelper::create(
            statusCode: $statusCode,
            headers: $headers,
            body: $body,
            totalMs: PageAuditResponseHelper::milliseconds($totalTime),
            ttfbMs: PageAuditResponseHelper::milliseconds($startTransferTime),
            isSessionUsed: $request->isSessionUsed
        );
    }
}
