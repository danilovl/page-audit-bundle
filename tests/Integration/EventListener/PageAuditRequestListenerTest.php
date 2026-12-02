<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\EventListener;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\PageAuditIsolationModes;
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\EventListener\PageAuditRequestListener;
use Danilovl\PageAuditBundle\Service\{
    PageAuditCollector,
    PageAuditDatabaseRegistry,
    PageAuditMetricsStorage,
    PageAuditSignatureService
};
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditKernelTestCase;
use Doctrine\DBAL\Connection;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\{
    Request,
    Response
};
use Symfony\Component\HttpKernel\Event\{
    RequestEvent,
    ResponseEvent,
    TerminateEvent
};
use Symfony\Component\HttpKernel\HttpKernelInterface;

class PageAuditRequestListenerTest extends PageAuditKernelTestCase
{
    private const string REQUEST_ID = 'abcdef0123456789abcdef01';

    private PageAuditRequestListener $listener;

    private PageAuditCollector $collector;

    private PageAuditSignatureService $signatureService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->listener = $this->service(PageAuditRequestListener::class);
        $this->collector = $this->service(PageAuditCollector::class);
        $this->signatureService = $this->service(PageAuditSignatureService::class);
        $this->service(Connection::class)->close();
    }

    public function testRequestWithoutHeaderIsNotAudited(): void
    {
        $request = Request::create('/page-audit/');

        $event = $this->dispatchRequest($request);

        $this->assertFalse($this->collector->isActive());
        $this->assertNull($event->getResponse());
    }

    #[DataProvider('provideInvalidHeaderIsIgnoredCases')]
    public function testInvalidHeaderIsIgnored(string $headerValue): void
    {
        $request = $this->createAuditRequest($headerValue);

        $event = $this->dispatchRequest($request);

        $this->assertFalse($this->collector->isActive());
        $this->assertNull($event->getResponse());
    }

    public function testTamperedSignatureIsIgnored(): void
    {
        $headerValue = $this->signatureService->sign(self::REQUEST_ID, null, self::ADMIN_EMAIL);
        $lastCharacter = mb_substr($headerValue, -1);
        $replacement = $lastCharacter === '0' ? '1' : '0';
        $tamperedValue = mb_substr($headerValue, 0, -1) . $replacement;
        $request = $this->createAuditRequest($tamperedValue);

        $this->dispatchRequest($request);

        $this->assertFalse($this->collector->isActive());
    }

    public function testValidSignatureStartsCollector(): void
    {
        $isolation = new PageAuditIsolationModes(['messenger' => 'drop']);
        $headerValue = $this->signatureService->sign(self::REQUEST_ID, null, self::ADMIN_EMAIL, $isolation);
        $request = $this->createAuditRequest($headerValue);

        $this->dispatchRequest($request);

        $this->assertTrue($this->collector->isActive());
        $this->assertSame(self::REQUEST_ID, $this->collector->getRequestId());
        $this->assertSame(self::ADMIN_EMAIL, $this->collector->getUsername());
        $this->assertFalse($this->collector->isSandbox());
        $messengerMode = $this->collector->mode(PageAuditIsolationKey::MESSENGER);
        $this->assertSame('drop', $messengerMode);
    }

    public function testValidSignatureSwitchesDatabase(): void
    {
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $databases = $registry->all();
        $copyReference = $databases[0]->getCopyReference();
        $headerValue = $this->signatureService->sign(self::REQUEST_ID, $copyReference);
        $request = $this->createAuditRequest($headerValue);

        $this->dispatchRequest($request);

        $this->assertTrue($this->collector->isSandbox());
        $sandboxDatabase = $this->collector->getSandboxParams()?->getDatabase();
        $this->assertSame($databases[0]->sandboxName, $sandboxDatabase);
        $this->assertStringEndsWith('test_page_audit.db', (string) $sandboxDatabase);
    }

    public function testUnknownDatabaseIsUnavailable(): void
    {
        $headerValue = $this->signatureService->sign(self::REQUEST_ID, 'copy:unknown');
        $request = $this->createAuditRequest($headerValue);

        $event = $this->dispatchRequest($request);

        $response = $event->getResponse();
        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(503, $response->getStatusCode());
        $this->assertFalse($this->collector->isActive());
    }

    public function testConnectedDatabaseIsNotSwitched(): void
    {
        $connection = $this->service(Connection::class);
        $connection->executeQuery('SELECT 1');
        $registry = $this->service(PageAuditDatabaseRegistry::class);
        $databases = $registry->all();
        $copyReference = $databases[0]->getCopyReference();
        $headerValue = $this->signatureService->sign(self::REQUEST_ID, $copyReference);
        $request = $this->createAuditRequest($headerValue);

        $event = $this->dispatchRequest($request);

        $response = $event->getResponse();
        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame(503, $response->getStatusCode());
    }

    public function testSubRequestIsNotAudited(): void
    {
        $headerValue = $this->signatureService->sign(self::REQUEST_ID);
        $request = $this->createAuditRequest($headerValue);

        $this->dispatchRequest($request, HttpKernelInterface::SUB_REQUEST);

        $this->assertFalse($this->collector->isActive());
    }

    public function testResponseSavesMetrics(): void
    {
        $headerValue = $this->signatureService->sign(self::REQUEST_ID);
        $request = $this->createAuditRequest($headerValue);
        $request->attributes->set('_route', 'page_audit_list');
        $request->attributes->set('_controller', 'PageAuditController::list');
        $this->dispatchRequest($request);
        $this->collector->addQuery('SELECT 1', 0.5);
        $kernel = static::$kernel;
        $this->assertNotNull($kernel);
        $response = new Response('ok');
        $responseEvent = new ResponseEvent(
            $kernel,
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response
        );

        $this->listener->onResponse($responseEvent);

        $metricsStorage = $this->service(PageAuditMetricsStorage::class);
        $metrics = $metricsStorage->pull(self::REQUEST_ID);
        $this->assertNotNull($metrics);
        $this->assertSame('page_audit_list', $metrics->route);
        $this->assertSame('PageAuditController::list', $metrics->controller);
        $this->assertSame(1, $metrics->queryCount);
        $this->assertTrue($this->collector->isFinished());

        $terminateEvent = new TerminateEvent($kernel, $request, $response);
        $this->listener->onTerminate($terminateEvent);

        $this->assertFalse($this->collector->isActive());
    }

    public static function provideInvalidHeaderIsIgnoredCases(): Generator
    {
        yield 'empty' => [''];
        yield 'random text' => ['not-a-signature'];
        yield 'wrong part count' => ['a.b.c'];
        yield 'invalid request id' => ['xyz.9999999999....0000'];
        yield 'expired' => ['abcdef0123456789abcdef01.1....0000'];
    }

    private function createAuditRequest(string $headerValue): Request
    {
        $request = Request::create('/page-audit/');
        $request->headers->set(PageAuditConstant::HEADER, $headerValue);

        return $request;
    }

    private function dispatchRequest(
        Request $request,
        int $requestType = HttpKernelInterface::MAIN_REQUEST
    ): RequestEvent
    {
        $kernel = static::$kernel;
        $this->assertNotNull($kernel);
        $event = new RequestEvent($kernel, $request, $requestType);
        $this->listener->onRequest($event);

        return $event;
    }
}
