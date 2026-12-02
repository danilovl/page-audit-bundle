<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditForm,
    PageAuditFormField,
    PageAuditOpenApi,
    PageAuditQueueItem,
    PageAuditRequestInputs,
    PageAuditRun,
    PageAuditScenario,
    PageAuditSettings,
    PageAuditValues
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Factory\PageAuditPayloadFactory;
use Danilovl\PageAuditBundle\Helper\{
    PageAuditFormHelper,
    PageAuditHtmlHelper
};
use Symfony\Component\Routing\Route;
use stdClass;

readonly class PageAuditWritePlanner
{
    private const string FORM_CONTENT_TYPE = 'application/x-www-form-urlencoded';

    private const string JSON_CONTENT_TYPE = 'application/json';

    private const string METHOD_POST = 'POST';

    private const string METHOD_DELETE = 'DELETE';

    public function __construct(
        private PageAuditSettings $settings,
        private PageAuditRouteCollector $pageAuditRouteCollector,
        private PageAuditPayloadFactory $pageAuditPayloadFactory,
        private PageAuditFormFiller $pageAuditFormFiller,
        private PageAuditPlaceholderResolver $pageAuditPlaceholderResolver,
        private PageAuditScenarioRegistry $pageAuditScenarioRegistry,
        private PageAuditRequestInputScanner $pageAuditRequestInputScanner,
        private PageAuditValueGuesser $pageAuditValueGuesser
    ) {}

    public function collectForms(
        PageAuditRun $run,
        string $html,
        string $pageUrl,
        PageAuditSettings $settings
    ): void {
        $forms = PageAuditFormHelper::forms($html, $pageUrl);
        foreach ($forms as $form) {
            $item = $this->createFormItem($run, $form, $pageUrl, $settings, false);
            if ($item !== null) {
                $run->forms[] = $item;
            }
        }
    }

    public function findFormItem(
        PageAuditRun $run,
        string $html,
        PageAuditQueueItem $item,
        PageAuditSettings $settings
    ): ?PageAuditQueueItem {
        $pageUrl = $item->referer ?? $item->url;
        $forms = PageAuditFormHelper::forms($html, $pageUrl);
        $baseRoute = preg_replace($this->settings->heuristics->ajaxRouteNamePattern, '', $item->route) ?? $item->route;
        $siblingItem = null;
        foreach ($forms as $form) {
            $formItem = $this->createFormItem($run, $form, $pageUrl, $settings, true);

            if ($formItem !== null && $formItem->route === $item->route) {
                return $formItem;
            }

            $isSibling = $formItem !== null && $baseRoute !== $item->route && $formItem->route === $baseRoute;

            if ($isSibling && $siblingItem === null) {
                $siblingItem = new PageAuditQueueItem(
                    url: $item->url,
                    route: $item->route,
                    type: $item->type,
                    source: PageAuditUrlSource::FORM,
                    method: $formItem->method,
                    body: $formItem->body,
                    contentType: $formItem->contentType,
                    attempt: $item->attempt,
                    referer: $formItem->referer,
                    files: $formItem->files,
                    isBearer: $formItem->isBearer,
                    fixAttempt: $item->fixAttempt,
                    isDatabaseUrl: $item->isDatabaseUrl
                );
            }
        }

        return $siblingItem;
    }

    public function plan(
        PageAuditRun $run,
        PageAuditSettings $settings,
        PageAuditOpenApi $openApi
    ): void {
        $items = $run->forms;
        $plannedRoutes = [];
        foreach ($run->forms as $form) {
            $formRouteName = $form->route;
            $plannedRoutes[$formRouteName] = true;
        }

        $writeRoutes = $this->pageAuditRouteCollector->writeRoutes($settings);
        foreach ($writeRoutes as $name => $route) {
            if (isset($plannedRoutes[$name])) {
                continue;
            }

            $guessUrl = $this->pageAuditRouteCollector->guessUrl($run, $name, 0);
            $siblingForm = $guessUrl->url === null ? null : $this->findSiblingForm($run, $writeRoutes, $name, $route);

            if ($siblingForm !== null) {
                $items[] = new PageAuditQueueItem(
                    url: $guessUrl->url,
                    route: $name,
                    type: $this->pageAuditRouteCollector->pageType($guessUrl->url),
                    source: PageAuditUrlSource::FORM,
                    method: $siblingForm->method,
                    body: $siblingForm->body,
                    contentType: $siblingForm->contentType,
                    referer: $siblingForm->referer,
                    files: $siblingForm->files,
                    isBearer: $siblingForm->isBearer,
                    isDatabaseUrl: $guessUrl->isFromDatabase
                );

                continue;
            }

            if ($guessUrl->url === null) {
                $writeMethod = $this->writeMethod($openApi, $route);
                $run->skippedRoutes[] = $this->pageAuditRouteCollector->createSkippedRoute($name, $route, $guessUrl, $writeMethod);

                continue;
            }

            $item = $this->createRouteItem($run, $openApi, $name, $route, $guessUrl->url, $guessUrl->isFromDatabase);
            if ($item === null) {
                $writeMethod = $this->writeMethod($openApi, $route);
                $run->skippedRoutes[] = $this->pageAuditRouteCollector->createSkippedRoute($name, $route, $guessUrl, $writeMethod, true);

                continue;
            }

            $items[] = $item;
        }

        $run->forms = [];
        $this->split($run, $items, $settings);
    }

    public function recheck(
        PageAuditRun $run,
        PageAuditSettings $settings,
        PageAuditOpenApi $openApi
    ): void {
        $items = [];
        $keptRoutes = [];
        $seen = [];
        foreach ($run->skippedRoutes as $skippedRoute) {
            $key = $skippedRoute->method . ' ' . $skippedRoute->route;
            $route = $this->pageAuditRouteCollector->getRoute($skippedRoute->route);
            $isRetryable = $skippedRoute->reason->isRetryable() && $route !== null && !isset($seen[$key]);

            if (!$isRetryable) {
                $keptRoutes[] = $skippedRoute;

                continue;
            }

            $guessUrl = $this->pageAuditRouteCollector->guessUrl($run, $skippedRoute->route, 0);
            $isSameUrl = $guessUrl->url === $skippedRoute->path;

            if ($guessUrl->url === null || $isSameUrl) {
                $keptRoutes[] = $skippedRoute;

                continue;
            }

            $item = $skippedRoute->isRead()
                ? $this->pageAuditRouteCollector->createItem($guessUrl->url, $skippedRoute->route, PageAuditUrlSource::DATABASE)
                : $this->createRouteItem($run, $openApi, $skippedRoute->route, $route, $guessUrl->url, $guessUrl->isFromDatabase);
            if ($item === null) {
                $keptRoutes[] = $skippedRoute;

                continue;
            }

            $seen[$key] = true;
            $items[] = $item;
        }

        $remainingRoutes = [];
        foreach ($keptRoutes as $keptRoute) {
            $key = $keptRoute->method . ' ' . $keptRoute->route;

            if (!isset($seen[$key])) {
                $remainingRoutes[] = $keptRoute;
            }
        }

        $run->skippedRoutes = $remainingRoutes;
        $this->split($run, $items, $settings);
    }

    public function isDelete(PageAuditQueueItem $item, PageAuditSettings $settings): bool
    {
        $isDeleteRoute = $this->pageAuditRouteCollector->isMatched($item->route, $settings->simulation->deleteRoutes);

        return $item->method === self::METHOD_DELETE || $isDeleteRoute;
    }

    /**
     * @param list<PageAuditQueueItem> $items
     */
    private function split(
        PageAuditRun $run,
        array $items,
        PageAuditSettings $settings
    ): void {
        foreach ($items as $item) {
            $isDelete = $this->isDelete($item, $settings);
            if ($isDelete) {
                $run->deleteQueue[] = $item;
            } else {
                $run->queue[] = $item;
            }
        }
    }

    private function writeMethod(PageAuditOpenApi $openApi, Route $route): string
    {
        $path = $route->getPath();
        $methods = $route->getMethods();
        $writeMethods = array_intersect(PageAuditRouteCollector::WRITE_METHODS, $methods);
        $writeMethods = array_values($writeMethods);
        foreach ($writeMethods as $writeMethod) {
            $hasOperation = $openApi->hasOperation($path, $writeMethod);
            if ($hasOperation) {
                return $writeMethod;
            }
        }

        return $writeMethods[0] ?? self::METHOD_POST;
    }

    private function createRouteItem(
        PageAuditRun $run,
        PageAuditOpenApi $openApi,
        string $name,
        Route $route,
        string $url,
        bool $isDatabaseUrl
    ): ?PageAuditQueueItem {
        $path = $route->getPath();
        $scenario = $this->pageAuditScenarioRegistry->get($name, $run);
        $method = $scenario->method ?? $this->writeMethod($openApi, $route);
        $type = $this->pageAuditRouteCollector->pageType($url);
        $hasOperation = $openApi->hasOperation($path, $method);
        $hasScenarioForm = $scenario !== null && ($scenario->form !== [] || $scenario->files !== []);
        $inputs = $this->pageAuditRequestInputScanner->scan($name);
        $isInputJson = $inputs->isJsonBody || $type === PageAuditPageType::API;
        $hasScenarioJson = $scenario !== null && $scenario->json !== [];
        $isJson = !$hasScenarioForm && ($hasOperation || $isInputJson || $hasScenarioJson);
        $body = '';

        if ($isJson) {
            $body = $this->createJsonBody($run, $openApi, $path, $method, $scenario, $name);
        } elseif ($scenario !== null) {
            $body = $this->resolveScenarioForm($run, $scenario);
        } elseif (!$inputs->body->isEmpty()) {
            $body = $this->createInputForm($run, $name);
        }

        if ($body === null) {
            return null;
        }

        $files = new PageAuditValues($scenario->files ?? []);

        $source = match (true) {
            $scenario !== null && $scenario->hasBody() => PageAuditUrlSource::SCENARIO,
            $hasOperation => PageAuditUrlSource::OPENAPI,
            !$inputs->body->isEmpty() => PageAuditUrlSource::CODE,
            default => PageAuditUrlSource::EMPTY_BODY
        };

        return new PageAuditQueueItem(
            url: $url,
            route: $name,
            type: $type,
            source: $source,
            method: $method,
            body: $body,
            contentType: $isJson ? self::JSON_CONTENT_TYPE : self::FORM_CONTENT_TYPE,
            files: $files,
            isBearer: $scenario !== null && $scenario->isBearer,
            isDatabaseUrl: $isDatabaseUrl
        );
    }

    private function createJsonBody(
        PageAuditRun $run,
        PageAuditOpenApi $openApi,
        string $path,
        string $method,
        ?PageAuditScenario $scenario,
        string $routeName
    ): ?string {
        $hasOperation = $openApi->hasOperation($path, $method);
        $json = $hasOperation ? $this->pageAuditPayloadFactory->createJson($run, $openApi, $path, $method) : $this->createInputJson($run, $routeName);

        if ($hasOperation) {
            $json = $this->completeJson($run, $json, $routeName);
        }

        if ($scenario === null || $scenario->json === []) {
            return $json;
        }

        $scenarioJson = $this->pageAuditPlaceholderResolver->resolveJson($run, $scenario->json);
        $hasMissing = $this->hasNull($scenarioJson);
        $payload = json_decode($json, true);

        if ($hasMissing || !is_array($scenarioJson)) {
            return null;
        }

        $payload = is_array($payload) ? array_replace_recursive($payload, $scenarioJson) : $scenarioJson;
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? null : $encoded;
    }

    private function completeJson(
        PageAuditRun $run,
        string $json,
        string $routeName
    ): string {
        $payload = json_decode($json);
        $inputs = $this->pageAuditRequestInputScanner->scan($routeName);

        if (!$payload instanceof stdClass) {
            return $json;
        }

        $keys = array_keys(get_object_vars($payload));
        foreach ($keys as $key) {
            $passwordValue = $this->pageAuditValueGuesser->passwordValue($run, (string) $key);
            if ($passwordValue !== null) {
                $payload->{$key} = $passwordValue;
            }
        }

        $values = $this->typedInputValues($run, $routeName);
        $typedValues = get_object_vars($values);
        foreach ($typedValues as $name => $value) {
            $isMissing = !property_exists($payload, $name);
            $isNullMismatch = !$isMissing && $payload->{$name} === null && !$inputs->isNullable($name);
            $isEmptyObjectMismatch = !$isMissing && $payload->{$name} instanceof stdClass && get_object_vars($payload->{$name}) === [] && is_scalar($value);

            if ($isMissing || $isNullMismatch || $isEmptyObjectMismatch) {
                $payload->{$name} = $value;
            }
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? $json : $encoded;
    }

    private function typedInputValues(PageAuditRun $run, string $routeName): stdClass
    {
        $values = $this->inputValues($run, $routeName);
        $inputs = $this->pageAuditRequestInputScanner->scan($routeName);
        $payload = new stdClass;
        foreach ($values->values as $name => $value) {
            $type = $inputs->type($name);
            $payload->{$name} = match ($type) {
                PageAuditRequestInputs::TYPE_INT => (int) $value,
                PageAuditRequestInputs::TYPE_FLOAT => (float) $value,
                PageAuditRequestInputs::TYPE_BOOL => true,
                default => $value
            };
        }

        return $payload;
    }

    private function createInputJson(PageAuditRun $run, string $routeName): string
    {
        $payload = $this->typedInputValues($run, $routeName);

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? '{}' : $encoded;
    }

    private function createInputForm(PageAuditRun $run, string $routeName): string
    {
        $values = $this->inputValues($run, $routeName);
        $fields = [];
        foreach ($values->values as $name => $value) {
            $fields[] = new PageAuditFormField(name: $name, value: $value, type: 'text', isRequired: false);
        }

        return PageAuditFormHelper::encode($fields);
    }

    private function inputValues(PageAuditRun $run, string $routeName): PageAuditValues
    {
        $values = new PageAuditValues;
        $inputs = $this->pageAuditRequestInputScanner->scan($routeName);
        foreach ($inputs->body->fields as $name => $candidates) {
            $type = $inputs->type($name);
            $isBool = $type === PageAuditRequestInputs::TYPE_BOOL;
            $value = $isBool ? '1' : $this->pageAuditValueGuesser->guess($run, $name, $candidates);
            $value ??= $this->pageAuditValueGuesser->fallback($name, $type);
            $values = $values->with($name, $value);
        }

        return $values;
    }

    private function resolveScenarioForm(PageAuditRun $run, PageAuditScenario $scenario): ?string
    {
        $values = $this->pageAuditPlaceholderResolver->resolveMap($run, $scenario->form);
        if ($values === null) {
            return null;
        }

        $fields = [];
        foreach ($values->values as $name => $value) {
            $fields[] = new PageAuditFormField(name: $name, value: $value, type: 'text', isRequired: false);
        }

        return PageAuditFormHelper::encode($fields);
    }

    private function hasNull(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (!is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            $isNull = $this->hasNull($item);
            if ($isNull) {
                return true;
            }
        }

        return false;
    }

    private function createFormItem(
        PageAuditRun $run,
        PageAuditForm $form,
        string $pageUrl,
        PageAuditSettings $settings,
        bool $isRefresh
    ): ?PageAuditQueueItem {
        $baseHost = parse_url($run->baseUrl, PHP_URL_HOST);
        $scenarioAction = $this->scenarioAction($run, $form);
        $actionUrl = $scenarioAction ?? PageAuditHtmlHelper::localUrl($form->action, $baseHost);
        $method = $scenarioAction === null ? $form->method : self::METHOD_POST;

        if ($actionUrl === null || $method !== self::METHOD_POST) {
            return null;
        }

        $match = $this->pageAuditRouteCollector->match($actionUrl, $settings, $method);
        $isCollected = !$isRefresh && $match !== null && $this->hasForm($run, $match->route);

        if ($match === null || $isCollected) {
            return null;
        }

        $scenario = $this->pageAuditScenarioRegistry->get($match->route, $run);
        $body = $this->pageAuditFormFiller->fill($run, $form, $scenario);
        if ($body === null) {
            return null;
        }

        $files = $this->pageAuditFormFiller->files($form, $scenario);

        return new PageAuditQueueItem(
            url: $actionUrl,
            route: $match->route,
            type: $this->pageAuditRouteCollector->pageType($actionUrl),
            source: PageAuditUrlSource::FORM,
            method: $method,
            body: $body,
            contentType: self::FORM_CONTENT_TYPE,
            referer: $pageUrl,
            files: $files,
            isBearer: $scenario !== null && $scenario->isBearer
        );
    }

    private function scenarioAction(PageAuditRun $run, PageAuditForm $form): ?string
    {
        if ($form->id === null) {
            return null;
        }

        $scenario = $this->pageAuditScenarioRegistry->findByFormId($form->id, $run);
        if ($scenario === null) {
            return null;
        }

        $guessUrl = $this->pageAuditRouteCollector->guessUrl($run, $scenario->route, 0);

        return $guessUrl->url;
    }

    /**
     * @param array<string, Route> $writeRoutes
     */
    private function findSiblingForm(
        PageAuditRun $run,
        array $writeRoutes,
        string $name,
        Route $route
    ): ?PageAuditQueueItem {
        $baseName = preg_replace($this->settings->heuristics->ajaxRouteNamePattern, '', $name) ?? $name;
        $basePath = preg_replace($this->settings->heuristics->ajaxPathPattern, '', $route->getPath()) ?? $route->getPath();
        $isAjax = $baseName !== $name || $basePath !== $route->getPath();
        if (!$isAjax) {
            return null;
        }

        foreach ($run->forms as $form) {
            $formRouteName = $form->route;
            $formRoute = $writeRoutes[$formRouteName] ?? null;
            $isSameName = $form->route === $baseName;
            $isSamePath = $formRoute !== null && $formRoute->getPath() === $basePath;

            if ($isSameName || $isSamePath) {
                return $form;
            }
        }

        return null;
    }

    private function hasForm(PageAuditRun $run, string $route): bool
    {
        foreach ($run->forms as $form) {
            if ($form->route === $route) {
                return true;
            }
        }

        return false;
    }
}
