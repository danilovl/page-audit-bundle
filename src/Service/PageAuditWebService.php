<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditCacheCleanup,
    PageAuditSettings
};
use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Symfony\Component\HttpFoundation\{
    JsonResponse,
    RedirectResponse,
    Request,
    Response
};
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\{
    CsrfToken,
    CsrfTokenManagerInterface
};
use Twig\Environment;

readonly class PageAuditWebService
{
    private const string TOKEN_FIELD = '_token';

    private const string JSON_FORMAT = 'json';

    private const string TOKEN_HEADER = 'X-CSRF-Token';

    public const string ERROR_FLASH = 'page_audit_error';

    private const string STORAGE_TEMPLATE = '@PageAudit/include/_storage.html.twig';

    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private AuthorizationCheckerInterface $authorizationChecker,
        private PageAuditSettings $settings
    ) {}

    public function denyUnlessGranted(): void
    {
        $role = $this->settings->role;
        $isGranted = $this->authorizationChecker->isGranted($role);
        if (!$isGranted) {
            throw new AccessDeniedHttpException;
        }
    }

    public function checkCsrf(Request $request): void
    {
        $value = $request->request->getString(self::TOKEN_FIELD);
        if ($value === '') {
            $value = $request->headers->get(self::TOKEN_HEADER) ?? '';
        }

        $token = new CsrfToken(PageAuditConstant::CSRF_TOKEN_ID, $value);
        $isValid = $this->csrfTokenManager->isTokenValid($token);
        if (!$isValid) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }

    public function addError(Request $request, string $message): void
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(self::ERROR_FLASH, $message);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(string $template, array $context): Response
    {
        $content = $this->twig->render($template, $context);

        return new Response($content);
    }

    /**
     * @param list<string> $deletedIds
     */
    public function deletedResponse(
        Request $request,
        array $deletedIds,
        PageAuditCacheCleanup $storage
    ): Response {
        $isJson = $request->getPreferredFormat() === self::JSON_FORMAT;
        if ($isJson) {
            $csrfToken = $this->csrfTokenManager->getToken(PageAuditConstant::CSRF_TOKEN_ID);
            $storageContext = [
                'storage' => $storage,
                'csrfToken' => $csrfToken->getValue()
            ];
            $storageHtml = $this->twig->render(self::STORAGE_TEMPLATE, $storageContext);
            $data = [
                'deleted' => $deletedIds,
                'storage' => $storageHtml
            ];

            return new JsonResponse($data);
        }

        return $this->redirectToRoute('page_audit_list');
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function redirectToRoute(string $route, array $parameters = []): RedirectResponse
    {
        $url = $this->urlGenerator->generate($route, $parameters);

        return new RedirectResponse($url);
    }
}
