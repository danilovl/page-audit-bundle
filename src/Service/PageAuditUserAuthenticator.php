<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\{
    UserInterface,
    UserProviderInterface
};
use Throwable;

readonly class PageAuditUserAuthenticator
{
    public const string SESSION_COOKIE_ATTRIBUTE = '_page_audit_session_cookie';

    private const string SESSION_KEY_PREFIX = '_security_';

    /**
     * @param UserProviderInterface<UserInterface> $userProvider
     */
    public function __construct(
        private Security $security,
        private TokenStorageInterface $tokenStorage,
        #[Autowire(service: 'security.user_providers')]
        private UserProviderInterface $userProvider
    ) {}

    public function authenticate(Request $request, string $username): void
    {
        $firewallConfig = $this->security->getFirewallConfig($request);
        if ($firewallConfig === null || !$firewallConfig->isSecurityEnabled()) {
            return;
        }

        try {
            $user = $this->userProvider->loadUserByIdentifier($username);
        } catch (Throwable) {
            return;
        }

        $token = new UsernamePasswordToken($user, $firewallConfig->getName(), $user->getRoles());

        if ($firewallConfig->isStateless()) {
            $this->tokenStorage->setToken($token);

            return;
        }

        $hasSession = $request->hasSession();
        if (!$hasSession) {
            return;
        }

        $context = $firewallConfig->getContext() ?? $firewallConfig->getName();
        $sessionKey = self::SESSION_KEY_PREFIX . $context;
        $session = $request->getSession();
        $hasToken = $session->has($sessionKey);
        if (!$hasToken) {
            $serializedToken = serialize($token);
            $session->set($sessionKey, $serializedToken);
        }

        $hasPreviousSession = $request->hasPreviousSession();
        if (!$hasPreviousSession) {
            $sessionName = $session->getName();
            $request->cookies->set($sessionName, $session->getId());
            $request->attributes->set(self::SESSION_COOKIE_ATTRIBUTE, $sessionName);
        }
    }

    public function removeSessionCookie(Request $request): void
    {
        $sessionName = $request->attributes->get(self::SESSION_COOKIE_ATTRIBUTE);
        if (is_string($sessionName)) {
            $request->cookies->remove($sessionName);
        }
    }
}
