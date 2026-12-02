<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditCredentials,
    PageAuditOpenApi,
    PageAuditQueueItem,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Helper\PageAuditArrayHelper;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

class PageAuditOpenApiProvider
{
    private const string DOCUMENTS_KEY = 'documents';

    private const string DOCUMENT_FILE_PATTERN = '~\.(json|ya?ml)$~i';

    private ?string $runId = null;

    private ?PageAuditOpenApi $openApi = null;

    public function __construct(
        private readonly RouterInterface $router,
        private readonly PageAuditSettings $settings,
        private readonly PageAuditRequester $pageAuditRequester,
        private readonly PageAuditSignatureService $pageAuditSignatureService,
        private readonly PageAuditMetricsStorage $pageAuditMetricsStorage,
        private readonly PageAuditRunStorage $pageAuditRunStorage,
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir
    ) {}

    public function get(PageAuditRun $run, PageAuditCredentials $credentials): PageAuditOpenApi
    {
        if ($this->runId === $run->id && $this->openApi !== null) {
            return $this->openApi;
        }
        $data = $this->pageAuditRunStorage->getOpenApi($run->id);
        if ($data === null) {
            $documents = [];
            $sources = $this->sources();
            foreach ($sources as $source) {
                $entries = $this->expand($source);
                foreach ($entries as $entry) {
                    $document = $this->load($run, $credentials, $entry);
                    if ($document !== null) {
                        $documents[] = $document;
                    }
                }
            }

            $data = [self::DOCUMENTS_KEY => $documents];
            $this->pageAuditRunStorage->saveOpenApi($run->id, $data, $this->settings->ttlSeconds);
        }

        $openApi = new PageAuditOpenApi;
        $documents = PageAuditArrayHelper::rows($data, self::DOCUMENTS_KEY);
        foreach ($documents as $document) {
            $documentOpenApi = PageAuditOpenApi::fromArray($document);
            $openApi = $openApi->merge($documentOpenApi);
        }

        $this->runId = $run->id;
        $this->openApi = $openApi;

        return $this->openApi;
    }

    /**
     * @return list<string>
     */
    public function sources(): array
    {
        if ($this->settings->simulation->openApiSources !== []) {
            return $this->settings->simulation->openApiSources;
        }

        $detectedUrl = $this->detectUrl();

        return $detectedUrl === null ? [] : [$detectedUrl];
    }

    private function detectUrl(): ?string
    {
        $routes = $this->router->getRouteCollection();
        foreach ($this->settings->heuristics->openApiRouteNames as $routeName) {
            $route = $routes->get($routeName);
            if ($route !== null) {
                return $this->generate($routeName);
            }
        }

        foreach ($routes->all() as $name => $route) {
            $path = $route->getPath();
            $methods = $route->getMethods();
            $isGet = $methods === [] || in_array('GET', $methods, true);
            $isDoc = preg_match($this->settings->heuristics->openApiPathPattern, $path) === 1 && str_contains($path, '.json');

            if ($isGet && $isDoc) {
                return $this->generate($name);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function expand(string $source): array
    {
        $isExternal = $this->isExternal($source);
        if ($isExternal) {
            return [$source];
        }

        $path = $this->absolutePath($source);
        $isPattern = strpbrk($source, '*?[') !== false;
        if ($isPattern) {
            $files = glob($path) ?: [];

            return $this->documentFiles($files);
        }

        if (is_dir($path)) {
            $files = [];
            $directoryIterator = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
            $iterator = new RecursiveIteratorIterator($directoryIterator);
            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->isFile()) {
                    $files[] = $file->getPathname();
                }
            }

            sort($files);

            return $this->documentFiles($files);
        }

        return is_file($path) ? [$path] : [$source];
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function documentFiles(array $files): array
    {
        $documentFiles = array_filter($files, static fn (string $file): bool => preg_match(self::DOCUMENT_FILE_PATTERN, $file) === 1);

        return array_values($documentFiles);
    }

    /**
     * @return array<mixed>|null
     */
    private function load(
        PageAuditRun $run,
        PageAuditCredentials $credentials,
        string $source
    ): ?array {
        $isExternal = $this->isExternal($source);
        $isFile = !$isExternal && is_file($source);

        try {
            $content = match (true) {
                $isExternal => $this->fetchExternalUrl($source),
                $isFile => (string) file_get_contents($source),
                default => $this->fetchApplicationUrl($run, $credentials, $source)
            };
        } catch (Throwable) {
            return null;
        }

        $data = $this->decode($content, $source);
        $isOpenApi = is_array($data) && (isset($data['openapi']) || isset($data['swagger']));

        return $isOpenApi ? $data : null;
    }

    private function isExternal(string $source): bool
    {
        return str_starts_with($source, 'http://') || str_starts_with($source, 'https://');
    }

    private function absolutePath(string $source): string
    {
        $isAbsolute = str_starts_with($source, '/');

        return $isAbsolute ? $source : $this->projectDir . '/' . $source;
    }

    private function fetchExternalUrl(string $url): string
    {
        $response = $this->httpClient->request('GET', $url);

        return $response->getContent();
    }

    private function fetchApplicationUrl(
        PageAuditRun $run,
        PageAuditCredentials $credentials,
        string $url
    ): string {
        $item = new PageAuditQueueItem(
            url: $url,
            route: '',
            type: PageAuditPageType::API,
            source: PageAuditUrlSource::ROUTE
        );

        $requestId = $this->pageAuditSignatureService->createRequestId();
        $response = $this->pageAuditRequester->request($run, $item, $requestId, $credentials, $this->settings->requestTimeout);
        $this->pageAuditMetricsStorage->pull($requestId);

        return $response->body;
    }

    private function decode(string $content, string $source): mixed
    {
        $data = json_decode($content, true);
        $isYaml = $data === null && preg_match('~\.ya?ml$~i', $source) === 1 && class_exists(Yaml::class);
        if (!$isYaml) {
            return $data;
        }

        try {
            return Yaml::parse($content);
        } catch (Throwable) {
            return null;
        }
    }

    private function generate(string $routeName): ?string
    {
        try {
            return $this->router->generate($routeName);
        } catch (Throwable) {
            return null;
        }
    }
}
