<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditCredentials,
    PageAuditHttpRequest,
    PageAuditQueueItem,
    PageAuditResponse,
    PageAuditRun,
    PageAuditSettings
};
use Danilovl\PageAuditBundle\Helper\PageAuditFormHelper;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\{
    PasswordAuthenticatedUserInterface,
    UserInterface,
    UserProviderInterface
};
use Throwable;

readonly class PageAuditRequester
{
    private const array DELETED_COOKIE_VALUES = ['', 'deleted'];

    private const string ANY_CSRF_TOKEN = '*';

    /**
     * @param UserProviderInterface<UserInterface> $userProvider
     */
    public function __construct(
        private PageAuditSettings $settings,
        #[Autowire(service: 'security.user_providers')]
        private UserProviderInterface $userProvider,
        private PageAuditSignatureService $pageAuditSignatureService,
        private PageAuditSandboxService $pageAuditSandboxService,
        private PageAuditHttpExecutor $pageAuditHttpExecutor,
        private EntityManagerInterface $entityManager,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
        private ?object $jwtTokenManager = null
    ) {}

    public function createCredentials(string $username): PageAuditCredentials
    {
        $jwtTokenManager = $this->jwtTokenManager;
        if (!$jwtTokenManager instanceof JWTTokenManagerInterface) {
            return new PageAuditCredentials;
        }

        try {
            $user = $this->userProvider->loadUserByIdentifier($username);
            $token = $jwtTokenManager->create($user);
        } catch (Throwable) {
            return new PageAuditCredentials;
        }

        return new PageAuditCredentials($token);
    }

    public function setSandboxPassword(PageAuditRun $run): void
    {
        $userClass = $run->userClass;
        $isHashable = $userClass !== null && is_a($userClass, PasswordAuthenticatedUserInterface::class, true);

        if (!$isHashable || $run->userId === null || $run->sandboxDatabase === null || $run->password === '') {
            return;
        }

        $metadata = $this->entityManager->getClassMetadata($userClass);
        $passwordField = null;
        foreach ($this->settings->heuristics->userPasswordFields as $field) {
            $hasField = $metadata->hasField($field);
            if ($hasField) {
                $passwordField = $field;

                break;
            }
        }

        if ($passwordField === null) {
            return;
        }

        $passwordHasher = $this->passwordHasherFactory->getPasswordHasher($userClass);
        $hash = $passwordHasher->hash($run->password);
        $this->pageAuditSandboxService->updatePassword(
            run: $run,
            table: $metadata->getTableName(),
            column: $metadata->getColumnName($passwordField),
            idColumn: $metadata->getSingleIdentifierColumnName(),
            id: $run->userId,
            hash: $hash
        );
    }

    public function request(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        string $requestId,
        PageAuditCredentials $credentials,
        int $timeout
    ): PageAuditResponse {
        $responses = $this->requestBatch($run, [$requestId => $item], $credentials, $timeout);

        return $responses[$requestId];
    }

    /**
     * @param array<string, PageAuditQueueItem> $items
     * @return array<string, PageAuditResponse>
     */
    public function requestBatch(
        PageAuditRun $run,
        array $items,
        PageAuditCredentials $credentials,
        int $timeout
    ): array {
        $requests = [];
        $lanes = [];
        $lane = 0;
        foreach ($items as $requestId => $item) {
            $requests[] = $this->createRequest($run, $item, $requestId, $credentials, $lane);
            $lanes[$requestId] = $lane;
            $lane = ($lane + 1) % max($run->concurrency, 1);
        }

        $isBatch = count($items) > 1;
        $concurrency = $isBatch ? $run->concurrency : 1;
        $responses = $this->pageAuditHttpExecutor->execute($requests, $timeout, $concurrency);
        foreach ($responses as $requestId => $response) {
            $responseLane = $lanes[$requestId] ?? 0;

            if ($response->isSessionUsed) {
                $this->storeCookies($run, $responseLane, $response->setCookies);
            }
        }

        return $responses;
    }

    /**
     * @param list<string> $setCookies
     */
    public function storeCookies(
        PageAuditRun $run,
        int $lane,
        array $setCookies
    ): void {
        $cookies = $run->getLaneCookies($lane);
        foreach ($setCookies as $setCookie) {
            $pair = explode(';', $setCookie, 2)[0];
            $parts = explode('=', $pair, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $name = mb_trim($parts[0]);
            $value = mb_trim($parts[1]);
            $isDeleted = in_array($value, self::DELETED_COOKIE_VALUES, true);
            if ($isDeleted) {
                $cookies = $cookies->without($name);

                continue;
            }

            $cookies = $cookies->with($name, $value);
        }

        $run->setLaneCookies($lane, $cookies);
    }

    private function createRequest(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        string $requestId,
        PageAuditCredentials $credentials,
        int $lane
    ): PageAuditHttpRequest {
        $isJson = $item->isJson();
        $isBearer = $credentials->bearerToken !== null && ($isJson || $item->isBearer);
        $signedUsername = $isBearer ? null : $run->username;
        $headers = [
            PageAuditConstant::HEADER => $this->pageAuditSignatureService->sign($requestId, $run->databaseReference, $signedUsername, $run->isolation),
            'Accept' => $isJson ? 'application/json' : 'text/html,application/json;q=0.9,*/*;q=0.8',
            'Accept-Encoding' => 'identity'
        ];

        foreach ($run->requestHeaders as $headerName => $headerValue) {
            $headers[$headerName] = $headerValue;
        }

        if (!$item->isRead()) {
            $headers['Origin'] = $run->baseUrl;
            $headers['Referer'] = $run->baseUrl . ($item->referer ?? $item->url);
            $headers['X-Requested-With'] = 'XMLHttpRequest';
        }

        if ($item->contentType !== null && $item->files->isEmpty()) {
            $headers['Content-Type'] = $item->contentType;
        }

        if ($isBearer) {
            $headers['Authorization'] = 'Bearer ' . $credentials->bearerToken;
        }

        $cookies = $run->getLaneCookies($lane);

        if (!$isBearer && !$cookies->isEmpty()) {
            $cookiePairs = [];
            foreach ($cookies->values as $name => $value) {
                $cookiePairs[] = $name . '=' . $value;
            }

            $headers['Cookie'] = implode('; ', $cookiePairs);
        }

        $csrfToken = $this->csrfToken($run, $item);

        if (!$isBearer && !$item->isRead() && $csrfToken !== null) {
            foreach ($this->settings->heuristics->csrfHeaders as $csrfHeader) {
                $headers[$csrfHeader] = $csrfToken;
            }
        }

        $body = $item->body;

        if (!$item->files->isEmpty()) {
            $formData = $this->createFormData($item);
            $preparedHeaders = $formData->getPreparedHeaders();
            $headers['Content-Type'] = $preparedHeaders->get('Content-Type')?->getBodyAsString() ?? 'multipart/form-data';
            $body = $formData->bodyToString();
        }

        $url = $run->baseUrl . $item->url;

        return new PageAuditHttpRequest(
            id: $requestId,
            method: $item->method,
            url: $url,
            headers: $headers,
            body: $body,
            isSessionUsed: !$isBearer
        );
    }

    private function csrfToken(PageAuditRun $run, PageAuditQueueItem $item): ?string
    {
        $route = $item->route;

        return $run->csrfTokens[$route] ?? $run->csrfTokens[self::ANY_CSRF_TOKEN] ?? null;
    }

    private function createFormData(PageAuditQueueItem $item): FormDataPart
    {
        $parts = [];
        $fields = PageAuditFormHelper::decode($item->body ?? '');
        foreach ($fields as $field) {
            $parts[] = [$field->name => $field->value];
        }

        foreach ($item->files->values as $name => $path) {
            $filePart = DataPart::fromPath($path);
            $parts[] = [$name => $filePart];
        }

        return new FormDataPart($parts);
    }
}
