<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditGuessResult,
    PageAuditGuessUrl,
    PageAuditOpenApi,
    PageAuditQueueItem,
    PageAuditRouteMatch,
    PageAuditRun,
    PageAuditSettings,
    PageAuditSkippedRoute,
    PageAuditValues
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditSkipReason,
    PageAuditUrlSource
};
use Symfony\Component\Routing\{
    Route,
    RouterInterface
};
use Danilovl\PageAuditBundle\Encoder\PageAuditParameterEncoderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Throwable;

readonly class PageAuditRouteCollector
{
    public const array WRITE_METHODS = ['POST', 'PATCH', 'PUT', 'DELETE'];

    private const array IGNORED_ATTRIBUTES = ['_route', '_controller', '_locale', '_format'];

    /**
     * @param iterable<PageAuditParameterEncoderInterface> $parameterEncoders
     */
    public function __construct(
        private PageAuditRouteNameResolver $pageAuditRouteNameResolver,
        private PageAuditSettings $settings,
        private RouterInterface $router,
        private PageAuditParameterResolver $pageAuditParameterResolver,
        private PageAuditPlaceholderResolver $pageAuditPlaceholderResolver,
        private PageAuditScenarioRegistry $pageAuditScenarioRegistry,
        private PageAuditRequestInputScanner $pageAuditRequestInputScanner,
        private PageAuditValueGuesser $pageAuditValueGuesser,
        #[AutowireIterator(PageAuditParameterEncoderInterface::TAG)]
        private iterable $parameterEncoders = []
    ) {}

    /**
     * @return list<PageAuditQueueItem>
     */
    public function initialItems(PageAuditSettings $settings): array
    {
        $pages = [];
        $apis = [];
        $routes = $this->router->getRouteCollection()->all();
        foreach ($routes as $name => $route) {
            $isAllowed = $this->isAllowed($name, $route, $settings);
            $requiredVariables = $this->requiredVariables($route);

            if (!$isAllowed || $requiredVariables !== []) {
                continue;
            }

            $url = $this->generate($name, new PageAuditValues);
            if ($url === null) {
                continue;
            }

            $item = $this->createItem($url, $name, PageAuditUrlSource::ROUTE);
            if ($item->type === PageAuditPageType::API) {
                $apis[] = $item;
            } else {
                $pages[] = $item;
            }
        }

        return [...$pages, ...$apis];
    }

    public function createItem(
        string $url,
        string $route,
        PageAuditUrlSource $source
    ): PageAuditQueueItem {
        return new PageAuditQueueItem(
            url: $url,
            route: $route,
            type: $this->pageType($url),
            source: $source
        );
    }

    public function pageType(string $url): PageAuditPageType
    {
        $path = parse_url($url, PHP_URL_PATH);
        $path = is_string($path) ? $path : $url;
        $isApi = $this->settings->heuristics->isApiPath($path);

        return $isApi ? PageAuditPageType::API : PageAuditPageType::PAGE;
    }

    public function match(
        string $url,
        PageAuditSettings $settings,
        string $method = PageAuditQueueItem::METHOD_GET
    ): ?PageAuditRouteMatch {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }

        $context = $this->router->getContext();
        $contextMethod = $context->getMethod();
        $context->setMethod($method);

        try {
            $attributes = $this->router->match($path);
        } catch (Throwable) {
            return null;
        } finally {
            $context->setMethod($contextMethod);
        }

        $routeName = $attributes['_route'] ?? null;
        if (!is_string($routeName)) {
            return null;
        }

        $route = $this->router->getRouteCollection()->get($routeName);
        if ($route === null) {
            return null;
        }

        $isRead = $method === PageAuditQueueItem::METHOD_GET;
        $parameters = $this->matchParameters($attributes);
        $isAllowed = $isRead ? $this->isAllowed($routeName, $route, $settings) : $this->isWriteAllowed($routeName, $route, $settings);
        if (!$isAllowed) {
            return null;
        }

        return new PageAuditRouteMatch(url: $url, route: $routeName, parameters: $parameters);
    }

    /**
     * @return list<string>
     */
    public function matchAllRoutes(string $url): array
    {
        $routes = [];
        $methods = [PageAuditQueueItem::METHOD_GET, ...self::WRITE_METHODS];
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return [];
        }

        $context = $this->router->getContext();
        $contextMethod = $context->getMethod();
        foreach ($methods as $method) {
            $context->setMethod($method);

            try {
                $attributes = $this->router->match($path);
            } catch (Throwable) {
                continue;
            }

            $routeName = $attributes['_route'] ?? null;
            if (is_string($routeName)) {
                $routes[$routeName] = true;
            }
        }

        $context->setMethod($contextMethod);

        return array_keys($routes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function matchParameters(array $attributes): PageAuditValues
    {
        $parameters = new PageAuditValues;
        foreach ($attributes as $name => $value) {
            $isIgnored = in_array($name, self::IGNORED_ATTRIBUTES, true);

            if ($isIgnored || !is_scalar($value)) {
                continue;
            }

            $parameters = $parameters->with($name, (string) $value);
        }

        return $parameters;
    }

    public function learn(PageAuditRun $run, PageAuditRouteMatch $match): void
    {
        $families = $this->pageAuditRouteNameResolver->families($match->route);
        foreach ($match->parameters->values as $variable => $value) {
            if ($variable !== 'id') {
                $anyKey = $this->pageAuditRouteNameResolver->key(PageAuditRouteNameResolver::ANY_FAMILY, $variable);
                $run->learnedParameters[$anyKey] ??= $value;
            }

            foreach ($families as $family) {
                $key = $this->pageAuditRouteNameResolver->key($family, $variable);
                $run->learnedParameters[$key] ??= $value;
            }
        }
    }

    public function guess(PageAuditRun $run, PageAuditSettings $settings): PageAuditGuessResult
    {
        $items = [];
        $skippedRoutes = [];
        $routes = $this->router->getRouteCollection()->all();
        foreach ($routes as $name => $route) {
            $isAllowed = $this->isAllowed($name, $route, $settings);
            $isVisited = isset($run->routeCounts[$name]);

            if (!$isAllowed || $isVisited) {
                continue;
            }

            $guessUrl = $this->guessUrl($run, $name, 0);
            if ($guessUrl->url === null) {
                $skippedRoutes[] = $this->createSkippedRoute($name, $route, $guessUrl);

                continue;
            }

            $source = $guessUrl->isFromDatabase ? PageAuditUrlSource::DATABASE : PageAuditUrlSource::GUESS;
            $items[] = $this->createItem($guessUrl->url, $name, $source);
        }

        return new PageAuditGuessResult(items: $items, skippedRoutes: $skippedRoutes);
    }

    public function guessUrl(
        PageAuditRun $run,
        string $routeName,
        int $attempt
    ): PageAuditGuessUrl {
        $route = $this->router->getRouteCollection()->get($routeName);
        if ($route === null) {
            return new PageAuditGuessUrl(url: null, missing: [], isFromDatabase: false);
        }

        $requiredVariables = $this->requiredVariables($route);
        $scenarioValues = $this->scenarioParameters($run, $routeName);
        if ($scenarioValues === null) {
            return new PageAuditGuessUrl(url: null, missing: $requiredVariables, isFromDatabase: true, hasNoRecords: true);
        }

        if (!$scenarioValues->isEmpty()) {
            $scenarioUrl = $this->generate($routeName, $scenarioValues);

            return new PageAuditGuessUrl(url: $scenarioUrl, missing: [], isFromDatabase: true);
        }

        $databaseValues = $this->pageAuditParameterResolver->entityValues($run, $routeName, $requiredVariables, $attempt);
        $entityVariables = $this->pageAuditParameterResolver->entityVariables($routeName, $requiredVariables);
        $parameters = new PageAuditValues;
        $missing = [];
        $hasNoRecords = false;
        foreach ($requiredVariables as $variable) {
            $isEntity = in_array($variable, $entityVariables, true);
            $value = $databaseValues->get($variable);

            if (!$isEntity) {
                $learnedValue = $this->learnedValue($run, $routeName, $variable);
                $isLearnedAllowed = $learnedValue !== null && $this->matchesRequirement($route, $variable, $learnedValue);
                $value = $isLearnedAllowed ? $learnedValue : $this->pageAuditParameterResolver->scalarValue($routeName, $variable);
                $value ??= $this->guessScalar($run, $route, $variable, $attempt);
            }

            if ($value === null) {
                $missing[] = $variable;
                $hasNoRecords = $hasNoRecords || $isEntity;

                continue;
            }

            $parameters = $parameters->with($variable, $value);
        }

        $url = $missing === [] ? $this->generate($routeName, $parameters) : null;

        return new PageAuditGuessUrl(
            url: $url,
            missing: $missing,
            isFromDatabase: !$databaseValues->isEmpty(),
            hasNoRecords: $hasNoRecords
        );
    }

    public function countPlanned(PageAuditSettings $settings, int $maxPages): int
    {
        $readCount = 0;
        $routes = $this->router->getRouteCollection()->all();
        foreach ($routes as $name => $route) {
            $isAllowed = $this->isAllowed($name, $route, $settings);
            if ($isAllowed) {
                $readCount += $settings->maxUrlsPerRoute;
            }
        }

        $writeRoutes = $this->writeRoutes($settings);
        $readTotal = min($readCount, $maxPages);

        return $readTotal + count($writeRoutes);
    }

    /**
     * @return array<string, Route>
     */
    public function writeRoutes(PageAuditSettings $settings): array
    {
        $writeRoutes = [];
        $routes = $this->router->getRouteCollection()->all();
        foreach ($routes as $name => $route) {
            $isAllowed = $this->isWriteAllowed($name, $route, $settings);
            if ($isAllowed) {
                $writeRoutes[$name] = $route;
            }
        }

        return $writeRoutes;
    }

    public function isWriteSkipped(string $name, PageAuditSettings $settings): bool
    {
        $patterns = [...$settings->skipRoutes, ...$settings->simulation->skipRoutes];
        $isMatched = $this->isMatched($name, $patterns);
        $isScenarioSkipped = $this->pageAuditScenarioRegistry->isSkipped($name);

        return $isMatched || $isScenarioSkipped;
    }

    /**
     * @param list<string> $patterns
     */
    public function isMatched(string $name, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $isMatched = preg_match($pattern, $name) === 1;
            if ($isMatched) {
                return true;
            }
        }

        return false;
    }

    public function applyQuery(
        PageAuditRun $run,
        string $routeName,
        string $url,
        PageAuditOpenApi $openApi
    ): ?string {
        $hasQuery = str_contains($url, '?');
        if ($hasQuery) {
            return $url;
        }

        $scenario = $this->pageAuditScenarioRegistry->get($routeName, $run);
        if ($scenario !== null && $scenario->query !== []) {
            $query = $this->pageAuditPlaceholderResolver->resolveMap($run, $scenario->query);

            return $query === null ? null : $url . '?' . $query->toQuery();
        }

        $query = $this->openApiQuery($run, $routeName, $openApi, true);
        $inputs = $this->pageAuditRequestInputScanner->scan($routeName);
        foreach ($inputs->requiredQuery as $name) {
            $hasValue = $query->has($name);
            if ($hasValue) {
                continue;
            }

            $candidates = $inputs->query->candidates($name);
            $value = $this->pageAuditValueGuesser->guess($run, $name, $candidates);
            $value ??= $this->pageAuditValueGuesser->fallback($name, $inputs->type($name));
            $query = $query->with($name, $value);
        }

        return $query->isEmpty() ? $url : $url . '?' . $query->toQuery();
    }

    public function fillQuery(
        PageAuditRun $run,
        string $routeName,
        string $url,
        PageAuditOpenApi $openApi
    ): ?string {
        $path = parse_url($url, PHP_URL_PATH);
        $currentQuery = parse_url($url, PHP_URL_QUERY);
        $query = [];

        if (is_string($currentQuery)) {
            parse_str($currentQuery, $query);
        }

        $openApiQuery = $this->openApiQuery($run, $routeName, $openApi, false);
        $inputs = $this->pageAuditRequestInputScanner->scan($routeName);
        $isChanged = false;
        foreach ($openApiQuery->values as $name => $value) {
            if (!array_key_exists($name, $query)) {
                $query[$name] = $value;
                $isChanged = true;
            }
        }

        foreach ($inputs->query->fields as $name => $candidates) {
            if (array_key_exists($name, $query)) {
                continue;
            }

            $value = $this->pageAuditValueGuesser->guess($run, $name, $candidates);
            if ($value !== null) {
                $query[$name] = $value;
                $isChanged = true;
            }
        }

        if (!$isChanged || !is_string($path)) {
            return null;
        }

        return $path . '?' . http_build_query($query);
    }

    private function openApiQuery(
        PageAuditRun $run,
        string $routeName,
        PageAuditOpenApi $openApi,
        bool $isRequiredOnly
    ): PageAuditValues {
        $query = new PageAuditValues;
        $route = $this->getRoute($routeName);
        if ($route === null) {
            return $query;
        }

        $parameters = $openApi->queryParameters($route->getPath(), PageAuditQueueItem::METHOD_GET);
        foreach ($parameters as $parameter) {
            if ($isRequiredOnly && !$parameter->isRequired) {
                continue;
            }

            $value = $this->pageAuditValueGuesser->guess($run, $parameter->name, $parameter->enum, $parameter);
            $value ??= $parameter->isRequired ? $this->pageAuditValueGuesser->fallback($parameter->name, $parameter->type) : null;

            if ($value !== null) {
                $query = $query->with($parameter->name, $value);
            }
        }

        return $query;
    }

    private function scenarioParameters(PageAuditRun $run, string $routeName): ?PageAuditValues
    {
        $scenario = $this->pageAuditScenarioRegistry->get($routeName, $run);
        $hasClassScenario = $this->pageAuditScenarioRegistry->hasClassScenario($routeName);

        if ($scenario === null && $hasClassScenario) {
            return null;
        }

        if ($scenario === null || $scenario->params === []) {
            return new PageAuditValues;
        }

        return $this->pageAuditPlaceholderResolver->resolveMap($run, $scenario->params);
    }

    private function guessScalar(
        PageAuditRun $run,
        Route $route,
        string $variable,
        int $attempt
    ): ?string {
        $value = $this->pageAuditValueGuesser->guess($run, $variable, [], null, $attempt);
        if ($value === null) {
            return null;
        }

        $requirement = $route->getRequirement($variable);
        if ($requirement === null) {
            return $value;
        }

        $pattern = '~^(?:' . $requirement . ')$~';
        $isMatched = @preg_match($pattern, $value) === 1;

        return $isMatched ? $value : null;
    }

    public function createSkippedRoute(
        string $name,
        Route $route,
        PageAuditGuessUrl $guessUrl,
        string $method = PageAuditQueueItem::METHOD_GET,
        bool $hasNoRecords = false
    ): PageAuditSkippedRoute {
        $isNoRecords = $hasNoRecords || $guessUrl->hasNoRecords;
        $reason = $isNoRecords ? PageAuditSkipReason::NO_RECORDS : PageAuditSkipReason::NO_PARAMETERS;

        return new PageAuditSkippedRoute(
            route: $name,
            path: $route->getPath(),
            reason: $reason,
            detail: implode(', ', $guessUrl->missing),
            method: $method
        );
    }

    public function getRoute(string $name): ?Route
    {
        return $this->router->getRouteCollection()->get($name);
    }

    private function learnedValue(
        PageAuditRun $run,
        string $routeName,
        string $variable
    ): ?string {
        $keys = [];

        if ($variable !== 'id') {
            $keys[] = $this->pageAuditRouteNameResolver->key(PageAuditRouteNameResolver::ANY_FAMILY, $variable);
        }

        $families = $this->pageAuditRouteNameResolver->families($routeName);
        foreach ($families as $family) {
            $keys[] = $this->pageAuditRouteNameResolver->key($family, $variable);
        }

        $variableFamily = $this->pageAuditRouteNameResolver->familyFromVariable($variable);
        if ($variableFamily !== null) {
            $variableFamilies = $this->pageAuditRouteNameResolver->families($variableFamily);
            foreach ($variableFamilies as $family) {
                $keys[] = $this->pageAuditRouteNameResolver->key($family, 'id');
            }
        }

        foreach ($keys as $key) {
            $value = $run->learnedParameters[$key] ?? null;
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function isAllowed(
        string $name,
        Route $route,
        PageAuditSettings $settings
    ): bool {
        $methods = $route->getMethods();
        $isGet = $methods === [] || in_array(PageAuditQueueItem::METHOD_GET, $methods, true);
        if (!$isGet) {
            return false;
        }

        $isSkipped = $this->isMatched($name, $settings->skipRoutes);
        $isScenarioSkipped = $this->pageAuditScenarioRegistry->isSkipped($name);

        return !$isSkipped && !$isScenarioSkipped;
    }

    private function isWriteAllowed(
        string $name,
        Route $route,
        PageAuditSettings $settings
    ): bool {
        $methods = $route->getMethods();
        $writeMethods = array_intersect($methods, self::WRITE_METHODS);
        if ($writeMethods === []) {
            return false;
        }

        $isSkipped = $this->isWriteSkipped($name, $settings);

        return !$isSkipped;
    }

    /**
     * @return list<string>
     */
    public function requiredVariables(Route $route): array
    {
        $required = [];
        $compiledRoute = $route->compile();
        $pathVariables = $compiledRoute->getPathVariables();
        foreach ($pathVariables as $variable) {
            $hasDefault = $route->hasDefault($variable);
            if (!$hasDefault) {
                $required[] = $variable;
            }
        }

        return $required;
    }

    private function matchesRequirement(
        Route $route,
        string $variable,
        string $value
    ): bool {
        $requirement = $route->getRequirement($variable);
        if ($requirement === null) {
            return true;
        }

        $pattern = '~^(?:' . $requirement . ')$~';

        return @preg_match($pattern, $value) === 1;
    }

    private function generate(string $name, PageAuditValues $parameters): ?string
    {
        $parameters = $this->encodeParameters($name, $parameters);

        try {
            return $this->router->generate($name, $parameters->values);
        } catch (Throwable) {
            return null;
        }
    }

    private function encodeParameters(string $name, PageAuditValues $parameters): PageAuditValues
    {
        $route = $this->router->getRouteCollection()->get($name);
        if ($route === null) {
            return $parameters;
        }

        foreach ($parameters->values as $variable => $text) {
            $requirement = $route->getRequirement($variable);
            if ($requirement === null) {
                continue;
            }

            $pattern = '~^(?:' . $requirement . ')$~';
            $isMatched = @preg_match($pattern, $text) === 1;
            if ($isMatched) {
                continue;
            }

            foreach ($this->parameterEncoders as $parameterEncoder) {
                $encoded = $parameterEncoder->encode($text);
                $isEncodedMatched = $encoded !== null && @preg_match($pattern, $encoded) === 1;
                if ($isEncodedMatched) {
                    $parameters = $parameters->with($variable, $encoded);

                    break;
                }
            }
        }

        return $parameters;
    }
}
