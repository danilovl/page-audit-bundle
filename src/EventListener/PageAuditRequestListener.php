<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\EventListener;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditConnectionParams,
    PageAuditSettings
};
use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\Factory\{
    PageAuditExceptionFactory
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditCollector,
    PageAuditDatabaseRegistry,
    PageAuditMetricsStorage,
    PageAuditSignatureService,
    PageAuditUserAuthenticator
};
use Doctrine\DBAL\{
    Connection
};
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\{
    ControllerArgumentsEvent,
    ControllerEvent,
    ExceptionEvent,
    RequestEvent,
    ResponseEvent,
    TerminateEvent
};
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\Profiler\Profiler;

readonly class PageAuditRequestListener implements EventSubscriberInterface
{
    private const int FIRST = 4_096;

    private const int BEFORE_FIREWALL = 9;

    private const int LAST = -4_096;

    private const int BEFORE_SESSION = 2_048;

    public function __construct(
        private PageAuditCollector $pageAuditCollector,
        private PageAuditSignatureService $pageAuditSignatureService,
        private PageAuditMetricsStorage $pageAuditMetricsStorage,
        private PageAuditSettings $settings,
        private PageAuditUserAuthenticator $pageAuditUserAuthenticator,
        private PageAuditExceptionFactory $pageAuditExceptionFactory,
        private PageAuditDatabaseRegistry $pageAuditDatabaseRegistry,
        private Connection $connection,
        private ?Profiler $profiler = null
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [
                ['onRequest', self::FIRST],
                ['onAuthenticate', self::BEFORE_FIREWALL]
            ],
            KernelEvents::EXCEPTION => ['onException', self::FIRST],
            KernelEvents::CONTROLLER => ['onController', self::LAST],
            KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', self::LAST],
            KernelEvents::RESPONSE => [
                ['onResponseSession', self::BEFORE_SESSION],
                ['onResponse', self::LAST]
            ],
            KernelEvents::TERMINATE => ['onTerminate', self::LAST]
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $headerValue = $request->headers->get(PageAuditConstant::HEADER);
        if ($headerValue === null) {
            return;
        }

        $signature = $this->pageAuditSignatureService->verify($headerValue);
        if ($signature === null) {
            return;
        }

        $sandboxParams = null;
        $databaseReference = $signature->databaseReference;
        if ($databaseReference !== null) {
            $sandboxParams = $this->resolveSandboxParams($databaseReference);
            if ($sandboxParams === null) {
                $response = new Response('Page audit sandbox is not available.', Response::HTTP_SERVICE_UNAVAILABLE);
                $event->setResponse($response);

                return;
            }
        }

        $requestTime = $request->server->get('REQUEST_TIME_FLOAT');
        $requestStartedAt = is_numeric($requestTime) ? (float) $requestTime : microtime(true);
        $this->pageAuditCollector->start($signature->requestId, $requestStartedAt, $sandboxParams, $signature->username, $signature->isolation);
        $this->profiler?->disable();
    }

    public function onException(ExceptionEvent $event): void
    {
        $isActive = $this->pageAuditCollector->isActive();

        if (!$isActive || !$event->isMainRequest()) {
            return;
        }

        $throwable = $event->getThrowable();
        $exception = $this->pageAuditExceptionFactory->create($throwable);
        $this->pageAuditCollector->setException($exception);
    }

    public function onAuthenticate(RequestEvent $event): void
    {
        $username = $this->pageAuditCollector->getUsername();

        if ($username === null || !$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $this->pageAuditUserAuthenticator->authenticate($request, $username);
    }

    public function onController(ControllerEvent $event): void
    {
        $isSandbox = $this->pageAuditCollector->isSandbox();

        if (!$isSandbox || !$event->isMainRequest()) {
            return;
        }
        $attributes = $event->getRequest()->attributes;
        foreach ($this->settings->sandboxRequestAttributes as $name => $value) {
            $attributes->set($name, $value);
        }
    }

    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->pageAuditCollector->markController();
        }
    }

    public function onResponseSession(ResponseEvent $event): void
    {
        if ($event->isMainRequest()) {
            $request = $event->getRequest();
            $this->pageAuditUserAuthenticator->removeSessionCookie($request);
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $requestId = $this->pageAuditCollector->getRequestId();
        $isFinished = $this->pageAuditCollector->isFinished();

        if ($requestId === null || $isFinished || !$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        $controller = $request->attributes->get('_controller');
        $metrics = $this->pageAuditCollector->finish(
            route: is_string($route) ? $route : null,
            controller: is_string($controller) ? $controller : null
        );

        $this->pageAuditMetricsStorage->save($requestId, $metrics);
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $this->pageAuditCollector->stop();
    }

    private function resolveSandboxParams(string $databaseReference): ?PageAuditConnectionParams
    {
        $target = $this->pageAuditDatabaseRegistry->resolve($databaseReference);
        $isConnected = $this->connection->isConnected();

        if ($target === null || $isConnected) {
            return null;
        }

        $isApplicationDriver = $this->pageAuditDatabaseRegistry->isApplicationDriver($target);

        return $isApplicationDriver ? $target->params : null;
    }
}
