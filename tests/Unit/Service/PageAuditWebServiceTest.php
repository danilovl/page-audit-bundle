<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\PageAuditCacheCleanup;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditSettingsTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\{
    JsonResponse,
    RedirectResponse,
    Request
};
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\{
    CsrfToken,
    CsrfTokenManagerInterface
};
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class PageAuditWebServiceTest extends TestCase
{
    use PageAuditSettingsTrait;

    private const string VALID_TOKEN = 'valid-token';

    public function testGrantedRolePasses(): void
    {
        $service = $this->createService(grantedRole: 'ROLE_ADMIN');

        $service->denyUnlessGranted();

        $this->addToAssertionCount(1);
    }

    public function testMissingRoleIsDenied(): void
    {
        $service = $this->createService(grantedRole: 'ROLE_USER');

        $this->expectException(AccessDeniedHttpException::class);

        $service->denyUnlessGranted();
    }

    public function testCsrfFromBodyIsAccepted(): void
    {
        $service = $this->createService();
        $request = Request::create(
            uri: '/page-audit/start',
            method: 'POST',
            parameters: ['_token' => self::VALID_TOKEN]
        );

        $service->checkCsrf($request);

        $this->addToAssertionCount(1);
    }

    public function testCsrfFromHeaderIsAccepted(): void
    {
        $service = $this->createService();
        $request = Request::create('/page-audit/start', 'POST');
        $request->headers->set('X-CSRF-Token', self::VALID_TOKEN);

        $service->checkCsrf($request);

        $this->addToAssertionCount(1);
    }

    public function testInvalidCsrfIsDenied(): void
    {
        $service = $this->createService();
        $request = Request::create(
            uri: '/page-audit/start',
            method: 'POST',
            parameters: ['_token' => 'wrong']
        );

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('Invalid CSRF token.');

        $service->checkCsrf($request);
    }

    public function testAddErrorWritesFlash(): void
    {
        $service = $this->createService();
        $request = Request::create('/page-audit/');
        $storage = new MockArraySessionStorage;
        $session = new Session($storage);
        $request->setSession($session);

        $service->addError($request, 'Something failed');

        $flashes = $session->getFlashBag()->get(PageAuditWebService::ERROR_FLASH);
        $this->assertSame(['Something failed'], $flashes);
    }

    public function testRenderReturnsContent(): void
    {
        $service = $this->createService();

        $response = $service->render('page.html.twig', ['title' => 'Audit']);

        $content = (string) $response->getContent();
        $this->assertSame('Audit', $content);
    }

    public function testDeletedResponseAsJson(): void
    {
        $service = $this->createService();
        $request = Request::create('/page-audit/delete', 'POST');
        $request->setRequestFormat('json');

        $storage = new PageAuditCacheCleanup(1, 1, 2, 0);

        $response = $service->deletedResponse($request, ['run-1', 'run-2'], $storage);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame('{"deleted":["run-1","run-2"],"storage":"1 report, 2 cleaned"}', $response->getContent());
    }

    public function testDeletedResponseRedirects(): void
    {
        $service = $this->createService();
        $request = Request::create('/page-audit/delete', 'POST');

        $storage = new PageAuditCacheCleanup(0, 0, 0, 0);

        $response = $service->deletedResponse($request, ['run-1'], $storage);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/page_audit_list?', $response->getTargetUrl());
    }

    public function testRedirectToRoute(): void
    {
        $service = $this->createService();

        $response = $service->redirectToRoute('page_audit_show', ['id' => 'run-1']);

        $this->assertSame('/page_audit_show?id=run-1', $response->getTargetUrl());
    }

    private function createService(string $grantedRole = 'ROLE_ADMIN'): PageAuditWebService
    {
        $templates = [
            'page.html.twig' => '{{ title }}',
            '@PageAudit/include/_storage.html.twig' => '{{ storage.reportCount }} report, {{ storage.cleanedCount }} cleaned'
        ];
        $loader = new ArrayLoader($templates);
        $twig = new Environment($loader);

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback($this->generateUrl(...));

        $csrfTokenManager = $this->createStub(CsrfTokenManagerInterface::class);
        $csrfTokenManager->method('isTokenValid')->willReturnCallback($this->isTokenValid(...));

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            static fn (mixed $attribute): bool => $attribute === $grantedRole
        );

        $settings = $this->createSettings();

        return new PageAuditWebService(
            $twig,
            $urlGenerator,
            $csrfTokenManager,
            $authorizationChecker,
            $settings
        );
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function generateUrl(string $route, array $parameters = []): string
    {
        $query = http_build_query($parameters);

        return '/' . $route . '?' . $query;
    }

    private function isTokenValid(CsrfToken $token): bool
    {
        return $token->getId() === PageAuditConstant::CSRF_TOKEN_ID && $token->getValue() === self::VALID_TOKEN;
    }
}
