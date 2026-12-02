<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditCredentials,
    PageAuditQueueItem,
    PageAuditResponse,
    PageAuditRun,
    PageAuditServerMetrics,
    PageAuditSettings,
    PageAuditSkippedRoute,
    PageAuditStartRequest,
    PageAuditValues
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditRunMode,
    PageAuditRunPhase,
    PageAuditRunStatus,
    PageAuditSkipReason,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Factory\{
    PageAuditPageFactory
};
use Danilovl\PageAuditBundle\Helper\PageAuditHtmlHelper;
use DateTimeImmutable;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

readonly class PageAuditCrawler
{
    private const int STATUS_BAD_REQUEST = 400;

    private const int STATUS_FORBIDDEN = 403;

    private const int STATUS_NOT_FOUND = 404;

    private const int STATUS_REDIRECT_MIN = 300;

    private const int STATUS_REDIRECT_MAX = 399;



    private const int MAX_LEARNED_VALUES = 2_000;

    private const string ANY_CSRF_TOKEN = '*';

    private const string CSRF_MESSAGE_PATTERN = '~csrf~i';

    private const array CSRF_REJECT_STATUSES = [400, 403, 419];

    private const array ROLE_CANDIDATE_REASONS = [
        PageAuditSkipReason::NO_RECORDS,
        PageAuditSkipReason::NO_PARAMETERS,
        PageAuditSkipReason::NOT_FOUND,
        PageAuditSkipReason::FORBIDDEN
    ];

    public function __construct(
        private PageAuditSettings $settings,
        private PageAuditRouteCollector $pageAuditRouteCollector,
        private PageAuditRequester $pageAuditRequester,
        private PageAuditSignatureService $pageAuditSignatureService,
        private PageAuditMetricsStorage $pageAuditMetricsStorage,
        private PageAuditRunStorage $pageAuditRunStorage,
        private PageAuditPageFactory $pageAuditPageFactory,
        private PageAuditSandboxService $pageAuditSandboxService,
        private PageAuditWritePlanner $pageAuditWritePlanner,
        private PageAuditFormFiller $pageAuditFormFiller,
        private PageAuditOpenApiProvider $pageAuditOpenApiProvider,
        private PageAuditDatabaseRegistry $pageAuditDatabaseRegistry,
        private PageAuditUserLocator $pageAuditUserLocator,
        private PageAuditIsolationService $pageAuditIsolationService,
        private PageAuditAccessChecker $pageAuditAccessChecker,
        private LoggerInterface $logger,
        #[Autowire('%kernel.environment%')]
        private string $kernelEnvironment
    ) {}

    public function create(
        PageAuditStartRequest $request,
        ?string $role = null,
        ?string $previousRunId = null
    ): PageAuditRun {
        $isolationChoice = $request->isolationChoice;
        $databaseChoice = $request->databaseChoice;
        $reference = $databaseChoice->existingReference ?? $this->copyReference($databaseChoice->copyKey);
        $target = $reference === null ? null : $this->pageAuditDatabaseRegistry->resolve($reference);
        if ($target === null) {
            throw new LogicException('The chosen database is not configured in page_audit.simulation.databases or does not match database_pattern.');
        }

        $isCopied = $databaseChoice->existingReference === null;
        $profile = $this->settings->isolation->findProfile($isolationChoice->profile);
        $runConcurrency = $request->concurrency ?? $this->settings->concurrency;
        $password = $this->pageAuditSignatureService->createRequestId();
        $run = new PageAuditRun(
            id: $this->pageAuditSignatureService->createRequestId(),
            status: PageAuditRunStatus::QUEUED,
            username: $role === null ? $request->username : '',
            baseUrl: mb_rtrim($request->baseUrl, '/'),
            environment: $this->kernelEnvironment,
            maxPages: $request->maxPages ?? $this->settings->maxPages,
            createdAt: new DateTimeImmutable,
            mode: PageAuditRunMode::SIMULATION,
            phase: PageAuditRunPhase::PREPARE,
            sandboxDatabase: $target->name,
            sourceDatabase: $target->isCopy ? $target->sourceName : null,
            databaseReference: $target->reference,
            isDatabaseCopied: $isCopied,
            userClass: $this->pageAuditUserLocator->userClass(),
            role: $role,
            previousRunId: $previousRunId,
            password: $isCopied ? 'Pa-' . $password : '',
            concurrency: max($runConcurrency, 1),
            isolationMode: $isolationChoice->mode ?? $this->settings->isolation->mode,
            isolation: $this->pageAuditIsolationService->resolve($isolationChoice),
            profile: $profile?->key,
            requestHeaders: $profile->headers ?? [],
            driver: $request->driver,
            transport: $request->transport
        );

        $this->pageAuditRunStorage->save($run, $this->settings->ttlSeconds);
        $this->addToHistory($run, $this->settings);

        return $run;
    }

    public function process(string $runId, bool $isBatch): bool
    {
        $run = $this->pageAuditRunStorage->get($runId);
        if ($run === null || !$run->status->isActive()) {
            return false;
        }

        $leaseToken = $this->pageAuditSignatureService->createRequestId();
        $leaseSeconds = $this->settings->getLeaseSeconds($run->isPageDriven());
        $isLeased = $this->pageAuditRunStorage->acquireLease($runId, $leaseToken, $leaseSeconds);
        if (!$isLeased) {
            return false;
        }

        $isSandboxBusy = $this->isSandboxBusy($run, $this->settings);
        if ($isSandboxBusy) {
            $this->pageAuditRunStorage->save($run, $this->settings->ttlSeconds);
            $this->pageAuditRunStorage->releaseLease($runId, $leaseToken);

            return true;
        }

        try {
            $this->processRun($run, $this->settings, $isBatch);
        } catch (Throwable $exception) {
            $this->logger->error('Page audit failed.', ['runId' => $runId, 'exception' => $exception]);
            $run->status = PageAuditRunStatus::FAILED;
            $run->error = $exception->getMessage();
            $run->finishedAt = new DateTimeImmutable;
        }

        $isActive = $run->status->isActive();

        if (!$isActive && $run->sandboxDatabase !== null) {
            $this->pageAuditRunStorage->releaseSandboxOwner($run->sandboxDatabase, $run->id);
        }

        $this->pageAuditRunStorage->save($run, $this->settings->ttlSeconds);
        $this->pageAuditRunStorage->releaseLease($runId, $leaseToken);

        return $isActive;
    }

    private function isSandboxBusy(PageAuditRun $run, PageAuditSettings $settings): bool
    {
        $sandbox = $run->sandboxDatabase;
        $isWaiting = $this->isWaiting($run);

        if ($sandbox === null || $isWaiting) {
            return false;
        }

        $ownerId = $this->pageAuditRunStorage->getSandboxOwner($sandbox);
        $ownerRun = $ownerId === null || $ownerId === $run->id ? null : $this->pageAuditRunStorage->get($ownerId);
        $isOwnerBusy = $ownerRun !== null && $ownerRun->status->isActive() && !$ownerRun->isStalled($settings->stalledSeconds);
        if ($isOwnerBusy) {
            return true;
        }

        $this->pageAuditRunStorage->setSandboxOwner($sandbox, $run->id, $settings->ttlSeconds);

        return false;
    }

    public function resume(PageAuditRun $run): void
    {
        $this->pageAuditRunStorage->clearCancel($run->id);

        if ($run->status === PageAuditRunStatus::FAILED) {
            $run->status = PageAuditRunStatus::RUNNING;
            $run->error = null;
            $run->finishedAt = null;
        }

        $this->pageAuditRunStorage->save($run, $this->settings->ttlSeconds);
    }

    public function cancel(PageAuditRun $run): void
    {
        $this->pageAuditRunStorage->requestCancel($run->id, $this->settings->ttlSeconds);
    }

    private function processRun(
        PageAuditRun $run,
        PageAuditSettings $settings,
        bool $isBatch
    ): void {
        $isWaiting = $this->isWaiting($run);
        if ($isWaiting) {
            return;
        }

        if ($run->status === PageAuditRunStatus::QUEUED) {
            $run->status = PageAuditRunStatus::RUNNING;
            $run->startedAt = new DateTimeImmutable;
        }

        if ($run->phase === PageAuditRunPhase::PREPARE) {
            $this->prepareEnvironment($run);
        }

        $credentials = $this->pageAuditRequester->createCredentials($run->username);

        if ($run->phase === PageAuditRunPhase::PREPARE) {
            $this->prepare($run, $settings, $credentials);

            if ($isBatch) {
                return;
            }
        }

        $deadline = microtime(true) + $settings->getRunSeconds($run->isPageDriven());
        while ($run->status->isActive()) {
            $isCancelRequested = $this->pageAuditRunStorage->isCancelRequested($run->id);
            if ($isCancelRequested) {
                $this->finish($run, PageAuditRunStatus::CANCELLED);

                return;
            }

            $isTimeOver = microtime(true) > $deadline;

            if ($isBatch && $isTimeOver) {
                return;
            }

            if ($run->queue === []) {
                $this->advance($run, $settings, $credentials);

                continue;
            }

            $isReadLimit = $run->phase === PageAuditRunPhase::READ && $run->getPageCount() >= $run->maxPages;
            if ($isReadLimit) {
                $this->skipQueue($run);

                continue;
            }

            $items = $this->takeBatch($run, $settings, $credentials);
            if ($items !== []) {
                $this->auditBatch($run, $items, $settings, $credentials);
            }

            $this->pageAuditRunStorage->save($run, $settings->ttlSeconds);
        }
    }

    /**
     * @return list<PageAuditQueueItem>
     */
    private function takeBatch(
        PageAuditRun $run,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): array {
        $isParallel = $run->phase === PageAuditRunPhase::READ && $run->concurrency > 1;
        if (!$isParallel) {
            $item = array_shift($run->queue);
            if ($item === null) {
                return [];
            }

            $item = $this->refreshDeleteItem($run, $item, $settings, $credentials);

            return $item === null ? [] : [$item];
        }

        $items = [];
        $limit = min($run->concurrency, $run->maxPages - $run->getPageCount());
        while ($run->queue !== [] && count($items) < $limit) {
            $item = $run->queue[0];
            if (!$item->isRead()) {
                break;
            }

            array_shift($run->queue);
            $items[] = $item;
        }

        if ($items === []) {
            $item = array_shift($run->queue);

            return $item === null ? [] : [$item];
        }

        return $items;
    }

    /**
     * @param list<PageAuditQueueItem> $items
     */
    private function auditBatch(
        PageAuditRun $run,
        array $items,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): void {
        $itemsById = [];
        foreach ($items as $item) {
            $requiredRoles = $this->pageAuditAccessChecker->requiredRoles($run, $item);
            if ($requiredRoles !== []) {
                $run->skippedRoutes[] = new PageAuditSkippedRoute(
                    route: $item->route,
                    path: $item->url,
                    reason: PageAuditSkipReason::ROLE,
                    detail: implode(', ', $requiredRoles),
                    method: $item->method
                );

                continue;
            }

            $requestId = $this->pageAuditSignatureService->createRequestId();
            $itemsById[$requestId] = $item;
        }

        if ($itemsById === []) {
            return;
        }

        $run->requestCount += count($itemsById);
        $isOverLimit = $run->requestCount > $run->getRequestLimit();
        if ($isOverLimit) {
            $run->error = sprintf('The run was stopped after %d requests: a route was probably retried in a loop.', $run->requestCount);
            $this->finish($run, PageAuditRunStatus::FAILED);

            return;
        }

        $responses = $this->pageAuditRequester->requestBatch($run, $itemsById, $credentials, $settings->requestTimeout);
        foreach ($itemsById as $requestId => $item) {
            $response = $responses[$requestId];
            $metrics = $this->pageAuditMetricsStorage->pull($requestId);

            try {
                $this->handle($run, $item, $response, $metrics, $settings, $credentials);
            } catch (Throwable $exception) {
                $this->logger->error('Page audit request failed.', [
                    'runId' => $run->id,
                    'url' => $item->url,
                    'exception' => $exception
                ]);
                $run->skippedRoutes[] = new PageAuditSkippedRoute(
                    route: $item->route,
                    path: $item->url,
                    reason: PageAuditSkipReason::ERROR,
                    detail: $exception->getMessage(),
                    method: $item->method
                );
            }
        }
    }

    private function refreshDeleteItem(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): ?PageAuditQueueItem {
        $isFreshWriteForm = $run->phase === PageAuditRunPhase::WRITE
            && $item->source === PageAuditUrlSource::FORM
            && $item->referer !== null
            && $item->fixAttempt === 0;
        if ($isFreshWriteForm) {
            $refreshedForm = $this->refreshDeleteForm($run, $item, $settings, $credentials);

            return $refreshedForm ?? $item;
        }

        if ($run->phase !== PageAuditRunPhase::DELETE) {
            return $item;
        }

        $refreshedItem = $item->source === PageAuditUrlSource::FORM
            ? $this->refreshDeleteForm($run, $item, $settings, $credentials)
            : $this->refreshDeleteUrl($run, $item);
        if ($refreshedItem !== null) {
            return $refreshedItem;
        }

        $run->skippedRoutes[] = new PageAuditSkippedRoute(
            route: $item->route,
            path: $item->url,
            reason: PageAuditSkipReason::NO_RECORDS,
            method: $item->method
        );

        return null;
    }

    private function formHtml(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): ?string {
        $isHtml = PageAuditHtmlHelper::isHtml($response->contentType);
        $isPage = $isHtml && $response->statusCode < self::STATUS_REDIRECT_MIN;

        if ($isPage || $item->isJson()) {
            return $response->body;
        }

        if ($item->referer === null) {
            return null;
        }

        $pageResponse = $this->fetchPage($run, $item->referer, $settings, $credentials);

        return $pageResponse->body;
    }

    private function refreshDeleteUrl(PageAuditRun $run, PageAuditQueueItem $item): ?PageAuditQueueItem
    {
        $guessUrl = $this->pageAuditRouteCollector->guessUrl($run, $item->route, $item->attempt);

        return $guessUrl->url === null ? null : $item->withAttempt($guessUrl->url, $item->attempt);
    }

    private function refreshDeleteForm(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): ?PageAuditQueueItem {
        if ($item->referer === null) {
            return $item;
        }

        $response = $this->fetchPage($run, $item->referer, $settings, $credentials);

        return $this->pageAuditWritePlanner->findFormItem($run, $response->body, $item, $settings);
    }

    private function fetchPage(
        PageAuditRun $run,
        string $url,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): PageAuditResponse {
        $pageItem = $this->pageAuditRouteCollector->createItem($url, '', PageAuditUrlSource::FORM);
        $requestId = $this->pageAuditSignatureService->createRequestId();
        $response = $this->pageAuditRequester->request($run, $pageItem, $requestId, $credentials, $settings->requestTimeout);
        $this->pageAuditMetricsStorage->pull($requestId);

        return $response;
    }

    public function isWaiting(PageAuditRun $run): bool
    {
        if (!$run->isWaiting() || $run->previousRunId === null) {
            return false;
        }

        $previousRun = $this->pageAuditRunStorage->get($run->previousRunId);

        return $previousRun !== null && $previousRun->status->isActive();
    }

    private function prepareEnvironment(PageAuditRun $run): void
    {
        if ($run->mode->isSimulation()) {
            $this->prepareSandbox($run);
        }

        $this->pageAuditUserLocator->resolve($run);

        if ($run->isDatabaseCopied) {
            $this->pageAuditRequester->setSandboxPassword($run);
        }
    }

    private function prepare(
        PageAuditRun $run,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): void {
        $run->phase = PageAuditRunPhase::READ;
        $run->plannedTotal = $this->pageAuditRouteCollector->countPlanned($settings, $run->maxPages);
        $items = $this->pageAuditRouteCollector->initialItems($settings);
        foreach ($items as $item) {
            $this->enqueue($run, $item, $settings, $credentials);
        }

        $this->pageAuditRunStorage->save($run, $settings->ttlSeconds);
    }

    private function prepareSandbox(PageAuditRun $run): void
    {
        $reference = $run->databaseReference;
        $target = $reference === null ? null : $this->pageAuditDatabaseRegistry->resolve($reference);
        if ($target === null) {
            throw new LogicException('The audit database is not configured in page_audit.simulation.databases.');
        }

        if ($run->isDatabaseCopied) {
            $this->pageAuditSandboxService->create($target);
        }

        $this->pageAuditIsolationService->prepare($run, $target);
    }

    private function copyReference(?string $copyKey): ?string
    {
        $databases = $this->pageAuditDatabaseRegistry->all();
        foreach ($databases as $database) {
            $isChosen = $copyKey === null || $database->key === $copyKey;

            if ($database->isCopySource && $isChosen) {
                return $database->getCopyReference();
            }
        }

        return null;
    }

    private function advance(
        PageAuditRun $run,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): void {
        if ($run->phase === PageAuditRunPhase::READ && !$run->isGuessed) {
            $run->isGuessed = true;
            $guessResult = $this->pageAuditRouteCollector->guess($run, $settings);
            $run->skippedRoutes = [...$run->skippedRoutes, ...$guessResult->skippedRoutes];
            foreach ($guessResult->items as $item) {
                $this->enqueue($run, $item, $settings, $credentials);
            }

            return;
        }

        $isSimulation = $run->mode->isSimulation();

        if ($run->phase === PageAuditRunPhase::READ && $isSimulation) {
            $openApi = $this->pageAuditOpenApiProvider->get($run, $credentials);
            $this->pageAuditWritePlanner->plan($run, $settings, $openApi);
            $run->phase = PageAuditRunPhase::WRITE;

            return;
        }

        if ($run->phase === PageAuditRunPhase::WRITE && !$run->isRechecked) {
            $run->isRechecked = true;
            $openApi = $this->pageAuditOpenApiProvider->get($run, $credentials);
            $this->pageAuditWritePlanner->recheck($run, $settings, $openApi);

            return;
        }

        if ($run->phase === PageAuditRunPhase::WRITE && $run->deleteQueue !== []) {
            $run->queue = $run->deleteQueue;
            $run->deleteQueue = [];
            $run->phase = PageAuditRunPhase::DELETE;

            return;
        }

        $this->finish($run, PageAuditRunStatus::FINISHED);
    }

    private function handle(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): void {
        $isRejected = $this->pageAuditFormFiller->isRejected($item, $response, $metrics);
        $fixedItem = null;
        $missingChoices = [];

        if ($isRejected) {
            $formHtml = $this->formHtml($run, $item, $response, $settings, $credentials);
            $fixedItem = $this->pageAuditFormFiller->fix($run, $item, $response, $metrics, $settings, $formHtml);
            $missingChoices = $fixedItem === null ? $this->pageAuditFormFiller->missingChoices($run, $item, $metrics, $formHtml) : [];
        }

        if ($missingChoices !== []) {
            $run->skippedRoutes[] = new PageAuditSkippedRoute(
                route: $item->route,
                path: $item->url,
                reason: PageAuditSkipReason::NO_RECORDS,
                detail: implode(', ', $missingChoices),
                method: $item->method
            );

            return;
        }

        if ($fixedItem !== null) {
            array_unshift($run->queue, $fixedItem);

            return;
        }

        $isQueryRetried = $this->retryWithQuery($run, $item, $response->statusCode, $credentials);
        if ($isQueryRetried) {
            return;
        }

        $isRetried = $this->retryWithRecord($run, $item, $response->statusCode, $settings);
        if ($isRetried) {
            return;
        }

        $skipReason = $this->resolveSkipReason($item, $response->statusCode);
        if ($skipReason !== null) {
            $run->skippedRoutes[] = new PageAuditSkippedRoute(
                route: $item->route,
                path: $item->url,
                reason: $skipReason
            );

            return;
        }

        $isCsrfWithoutForm = $this->isCsrfWithoutForm($item, $response, $metrics);
        if ($isCsrfWithoutForm) {
            $run->skippedRoutes[] = new PageAuditSkippedRoute(
                route: $item->route,
                path: $item->url,
                reason: PageAuditSkipReason::CSRF,
                method: $item->method
            );

            return;
        }

        $isRoleForbidden = $this->isRoleForbidden($run, $response, $metrics);
        if ($isRoleForbidden) {
            $roleDetail = 'HTTP 403 · ' . $run->role;
            $run->skippedRoutes[] = new PageAuditSkippedRoute(
                route: $item->route,
                path: $item->url,
                reason: PageAuditSkipReason::ROLE,
                detail: $roleDetail,
                method: $item->method
            );

            return;
        }

        $index = $run->getPageCount();
        $page = $this->pageAuditPageFactory->create($index, $item, $response, $metrics, $settings->thresholds);
        $run->pages[] = $page;

        if ($metrics !== null) {
            $this->pageAuditRunStorage->savePageMetrics($run->id, $index, $metrics, $settings->ttlSeconds);
        }

        $isFollowed = $item->isRead() && $run->phase === PageAuditRunPhase::READ;
        if ($isFollowed) {
            $this->followResponse($run, $item, $response, $settings, $credentials);
        }
    }

    private function followResponse(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): void {
        $isRedirect = $response->statusCode >= self::STATUS_REDIRECT_MIN && $response->statusCode <= self::STATUS_REDIRECT_MAX;
        $baseHost = parse_url($run->baseUrl, PHP_URL_HOST);

        if ($isRedirect && $response->location !== null) {
            $location = PageAuditHtmlHelper::localUrl($response->location, $baseHost);
            $this->enqueueUrl($run, $location, $settings, $credentials);
        }

        $isJson = str_contains($response->contentType, 'json');

        if ($isJson && !$isRedirect) {
            $jsonValues = PageAuditHtmlHelper::jsonValues($response->body);
            $this->learnPageData($run, $jsonValues, [], []);
        }

        $isHtml = PageAuditHtmlHelper::isHtml($response->contentType);

        if (!$isHtml || $isRedirect) {
            return;
        }

        $links = PageAuditHtmlHelper::links($response->body, $run->baseUrl);
        foreach ($links as $link) {
            $this->enqueueUrl($run, $link, $settings, $credentials);
        }

        $pageData = PageAuditHtmlHelper::pageData($response->body, $run->baseUrl);
        $this->learnPageData($run, $pageData->values, $pageData->csrfTokens, $pageData->urls);
        foreach ($pageData->urls as $url) {
            $this->enqueueUrl($run, $url, $settings, $credentials);
        }

        if ($run->mode->isSimulation()) {
            $this->pageAuditWritePlanner->collectForms($run, $response->body, $item->url, $settings);
        }
    }

    /**
     * @param list<string> $csrfTokens
     * @param list<string> $urls
     */
    private function learnPageData(
        PageAuditRun $run,
        PageAuditValues $values,
        array $csrfTokens,
        array $urls
    ): void {
        foreach ($values->values as $name => $value) {
            if (count($run->learnedValues) >= self::MAX_LEARNED_VALUES) {
                break;
            }

            $run->learnedValues[$name] ??= $value;
        }

        $csrfToken = $csrfTokens[0] ?? null;
        if ($csrfToken === null) {
            return;
        }

        $run->csrfTokens[self::ANY_CSRF_TOKEN] ??= $csrfToken;
        foreach ($urls as $url) {
            $routes = $this->pageAuditRouteCollector->matchAllRoutes($url);
            foreach ($routes as $route) {
                $run->csrfTokens[$route] ??= $csrfToken;
            }
        }
    }

    private function retryWithQuery(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        int $statusCode,
        PageAuditCredentials $credentials
    ): bool {
        $isRetryStatus = in_array($statusCode, $this->settings->heuristics->queryRetryStatuses, true);

        if (!$item->isRead() || $item->isQueryFilled || !$isRetryStatus || $item->route === '') {
            return false;
        }

        $openApi = $this->pageAuditOpenApiProvider->get($run, $credentials);
        $url = $this->pageAuditRouteCollector->fillQuery($run, $item->route, $item->url, $openApi);
        if ($url === null) {
            return false;
        }

        $retryItem = $item->withFilledQuery($url);
        array_unshift($run->queue, $retryItem);

        return true;
    }

    private function retryWithRecord(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        int $statusCode,
        PageAuditSettings $settings
    ): bool {
        $isRetryStatus = $item->isRead()
            ? $statusCode === self::STATUS_NOT_FOUND || $statusCode === self::STATUS_FORBIDDEN
            : in_array($statusCode, $this->settings->heuristics->recordRetryStatuses, true);
        $isDatabaseUrl = $item->source === PageAuditUrlSource::DATABASE || $item->isDatabaseUrl;
        $nextAttempt = $item->attempt + 1;
        $canRetry = $isDatabaseUrl && $nextAttempt < $settings->simulation->guessAttempts;

        if (!$isRetryStatus || !$canRetry) {
            return false;
        }

        $guessUrl = $this->pageAuditRouteCollector->guessUrl($run, $item->route, $nextAttempt);

        if ($guessUrl->url === null || $guessUrl->url === $item->url) {
            return false;
        }

        $retryItem = $item->withAttempt($guessUrl->url, $nextAttempt);
        array_unshift($run->queue, $retryItem);

        return true;
    }

    private function isCsrfWithoutForm(
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics
    ): bool {
        $isRejected = in_array($response->statusCode, self::CSRF_REJECT_STATUSES, true);

        if ($item->isRead() || $item->source === PageAuditUrlSource::FORM || !$isRejected) {
            return false;
        }

        $message = $metrics?->exception->message ?? $response->body;

        return preg_match(self::CSRF_MESSAGE_PATTERN, $message) === 1;
    }

    private function isRoleForbidden(
        PageAuditRun $run,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics
    ): bool {
        $isForbidden = $response->statusCode === self::STATUS_FORBIDDEN;

        if (!$isForbidden || $run->role === null) {
            return false;
        }

        $message = $metrics?->exception->message ?? $response->body;
        $isCsrf = preg_match(self::CSRF_MESSAGE_PATTERN, $message) === 1;

        return !$isCsrf;
    }

    private function resolveSkipReason(PageAuditQueueItem $item, int $statusCode): ?PageAuditSkipReason
    {
        if (!$item->isRead()) {
            return null;
        }

        $isGuessed = $item->source->isGuessed();

        return match (true) {
            $isGuessed && $statusCode === self::STATUS_NOT_FOUND => PageAuditSkipReason::NOT_FOUND,
            $isGuessed && $statusCode === self::STATUS_FORBIDDEN => PageAuditSkipReason::FORBIDDEN,
            $statusCode === self::STATUS_BAD_REQUEST => PageAuditSkipReason::BAD_REQUEST,
            default => null
        };
    }

    private function enqueueUrl(
        PageAuditRun $run,
        ?string $url,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): void {
        if ($url === null || isset($run->visitedUrls[$url])) {
            return;
        }

        $match = $this->pageAuditRouteCollector->match($url, $settings);
        if ($match === null) {
            $run->visitedUrls[$url] = false;

            return;
        }

        $this->pageAuditRouteCollector->learn($run, $match);
        $item = $this->pageAuditRouteCollector->createItem($url, $match->route, PageAuditUrlSource::LINK);
        $this->enqueue($run, $item, $settings, $credentials);
    }

    private function enqueue(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditSettings $settings,
        PageAuditCredentials $credentials
    ): void {
        $item = $this->applyReadQuery($run, $item, $credentials);
        if ($item === null) {
            return;
        }

        $route = $item->route;
        $url = $item->url;
        $routeCount = $run->routeCounts[$route] ?? 0;
        $run->visitedUrls[$url] = true;

        if ($routeCount >= $settings->maxUrlsPerRoute) {
            return;
        }

        $run->routeCounts[$route] = $routeCount + 1;
        $run->queue[] = $item;
    }

    private function applyReadQuery(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditCredentials $credentials
    ): ?PageAuditQueueItem {
        if (!$item->isRead()) {
            return $item;
        }

        $openApi = $this->pageAuditOpenApiProvider->get($run, $credentials);
        $url = $this->pageAuditRouteCollector->applyQuery($run, $item->route, $item->url, $openApi);
        if ($url === null) {
            return null;
        }

        return $url === $item->url ? $item : $item->withAttempt($url, $item->attempt);
    }

    private function skipQueue(PageAuditRun $run): void
    {
        foreach ($run->queue as $item) {
            $run->skippedRoutes[] = new PageAuditSkippedRoute(
                route: $item->route,
                path: $item->url,
                reason: PageAuditSkipReason::LIMIT
            );
        }

        $run->queue = [];
        $run->isGuessed = true;
    }

    private function finish(PageAuditRun $run, PageAuditRunStatus $status): void
    {
        $this->classifyRoleSkips($run);

        $run->status = $status;
        $run->finishedAt = new DateTimeImmutable;
    }

    private function classifyRoleSkips(PageAuditRun $run): void
    {
        if ($run->role === null) {
            return;
        }

        $skippedRoutes = [];
        foreach ($run->skippedRoutes as $skippedRoute) {
            $isCandidate = in_array($skippedRoute->reason, self::ROLE_CANDIDATE_REASONS, true);
            $requiredRoles = $isCandidate ? $this->pageAuditAccessChecker->requiredRolesForPath($run, $skippedRoute->path, $skippedRoute->method) : [];
            $isForbidden = $skippedRoute->reason === PageAuditSkipReason::FORBIDDEN;
            $isRoleSkip = $requiredRoles !== [] || $isForbidden;
            if (!$isRoleSkip) {
                $skippedRoutes[] = $skippedRoute;

                continue;
            }

            $detail = $requiredRoles === [] ? 'HTTP 403 · ' . $run->role : implode(', ', $requiredRoles);
            $skippedRoutes[] = new PageAuditSkippedRoute(
                route: $skippedRoute->route,
                path: $skippedRoute->path,
                reason: PageAuditSkipReason::ROLE,
                detail: $detail,
                method: $skippedRoute->method
            );
        }

        $run->skippedRoutes = $skippedRoutes;
    }

    private function addToHistory(PageAuditRun $run, PageAuditSettings $settings): void
    {
        $ids = $this->pageAuditRunStorage->listIds();
        array_unshift($ids, $run->id);
        $keptIds = array_slice($ids, 0, $settings->historyLimit);
        $removedIds = array_slice($ids, $settings->historyLimit);

        foreach ($removedIds as $removedId) {
            $removedRun = $this->pageAuditRunStorage->get($removedId);
            if ($removedRun !== null) {
                $this->pageAuditRunStorage->delete($removedRun);
                $this->pageAuditRunStorage->unregister($removedId, $settings->ttlSeconds);
            }
        }

        $this->pageAuditRunStorage->saveIds($keptIds, $settings->ttlSeconds);
        $this->pageAuditRunStorage->register($run, $settings->ttlSeconds);
    }
}
