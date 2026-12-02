<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\Command\Input\PageAuditRunInput;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabase,
    PageAuditDatabaseChoice,
    PageAuditIsolationChoice,
    PageAuditIsolationModes,
    PageAuditSettings,
    PageAuditStartRequest
};
use Danilovl\PageAuditBundle\Helper\PageAuditUrlHelper;
use Danilovl\PageAuditBundle\Model\PageAuditStartForm;
use Danilovl\PageAuditBundle\Service\PageAuditUserLocator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;

readonly class PageAuditStartRequestFactory
{
    private const string DEFAULT_URI_VARIABLE = 'DEFAULT_URI';

    private const string DATABASE_MODE_EXISTING = 'existing';

    private const string RUN_AS_ALL = 'all';

    private const string RUN_AS_ROLE_PREFIX = 'role:';

    private const string ASSIGNMENT_SEPARATOR = '=';

    private const string LIST_SEPARATOR = ',';

    private const string REFERENCE_SEPARATOR = ':';

    private const int MAX_CONCURRENCY = 64;

    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    private const string INVALID_BASE_URL = 'Base URL must be an http(s) address without query, fragment or credentials, for example http://nginx or https://app.test/sub.';

    public function __construct(
        private PageAuditSettings $settings,
        private PageAuditUserLocator $pageAuditUserLocator,
        private RouterInterface $router
    ) {}

    public function fromConsole(PageAuditRunInput $input): PageAuditStartRequest
    {
        $roles = $input->allRoles ? $this->pageAuditUserLocator->roles() : $this->roleList($input->role);
        $isRoleRun = $roles !== [null];

        if ($input->user === '' && !$isRoleRun) {
            throw new InvalidArgumentException('Option --user, --role or --all-roles is required.');
        }

        $baseUrl = $input->baseUrl === '' ? $this->contextUrl() : $input->baseUrl;
        if ($baseUrl === '') {
            throw new InvalidArgumentException('Option --base-url is required when page_audit.base_url and framework.router.default_uri are not set.');
        }

        $baseUrl = PageAuditUrlHelper::baseUrl($baseUrl);
        if ($baseUrl === null) {
            throw new InvalidArgumentException(self::INVALID_BASE_URL);
        }

        $existingReference = null;

        if ($input->database !== '') {
            $isReference = str_contains($input->database, self::REFERENCE_SEPARATOR);
            $existingReference = $isReference ? $input->database : PageAuditDatabase::DATABASE_PREFIX . $input->database;
        }

        $databaseChoice = new PageAuditDatabaseChoice(
            copyKey: $input->source === '' ? null : $input->source,
            existingReference: $existingReference
        );
        $isolationChoice = new PageAuditIsolationChoice(
            mode: $input->isolation === '' ? null : $input->isolation,
            profile: $input->envProfile === '' ? null : $input->envProfile,
            overrides: $this->assignments($input->set)
        );

        return new PageAuditStartRequest(
            username: $input->user,
            baseUrl: $baseUrl,
            databaseChoice: $databaseChoice,
            isolationChoice: $isolationChoice,
            roles: $roles,
            maxPages: $input->maxPages > 0 ? $input->maxPages : null,
            concurrency: $input->concurrency > 0 ? $input->concurrency : null
        );
    }

    public function fromForm(
        PageAuditStartForm $form,
        Request $request,
        string $username
    ): PageAuditStartRequest {
        $existingReference = $form->existingDatabase;
        $copyKey = $form->sourceDatabase;
        $isExisting = $form->databaseMode === self::DATABASE_MODE_EXISTING && $existingReference !== '';
        $databaseChoice = new PageAuditDatabaseChoice(
            copyKey: $isExisting || $copyKey === '' ? null : $copyKey,
            existingReference: $isExisting ? $existingReference : null
        );

        $mode = $form->isolationMode;
        $profile = $form->isolationProfile;
        $overrides = array_filter($form->isolation, static fn (string $value): bool => $value !== '');
        $isolationChoice = new PageAuditIsolationChoice(
            mode: $mode === '' ? null : $mode,
            profile: $profile === '' ? null : $profile,
            overrides: new PageAuditIsolationModes($overrides)
        );

        $concurrency = $form->concurrency;
        $baseUrl = $this->selectBaseUrl($form->baseUrl, $request);

        return new PageAuditStartRequest(
            username: $username,
            baseUrl: $baseUrl,
            databaseChoice: $databaseChoice,
            isolationChoice: $isolationChoice,
            roles: $this->runAsRoles($form->runAs),
            concurrency: $concurrency > 0 ? min($concurrency, self::MAX_CONCURRENCY) : null
        );
    }

    /**
     * @return list<string>
     */
    public function baseUrlOptions(Request $request): array
    {
        $requestUrl = $request->getSchemeAndHttpHost() . $request->getBasePath();
        $candidates = [
            $this->settings->baseUrl ?? '',
            $requestUrl,
            $this->defaultUri(),
            ...$this->settings->baseUrls
        ];

        $options = [];
        foreach ($candidates as $candidate) {
            $url = PageAuditUrlHelper::baseUrl($candidate);

            if ($url !== null) {
                $options[$url] = $url;
            }
        }

        return array_values($options);
    }

    private function selectBaseUrl(string $baseUrl, Request $request): string
    {
        $isEmpty = mb_trim($baseUrl) === '';
        if ($isEmpty) {
            $options = $this->baseUrlOptions($request);

            return $options[0] ?? $request->getSchemeAndHttpHost();
        }

        $selectedUrl = PageAuditUrlHelper::baseUrl($baseUrl);
        if ($selectedUrl === null) {
            throw new InvalidArgumentException(self::INVALID_BASE_URL);
        }

        return $selectedUrl;
    }

    /**
     * @return list<string|null>
     */
    private function runAsRoles(string $runAs): array
    {
        if ($runAs === self::RUN_AS_ALL) {
            return $this->pageAuditUserLocator->roles();
        }

        $isRole = str_starts_with($runAs, self::RUN_AS_ROLE_PREFIX);
        $role = mb_substr($runAs, mb_strlen(self::RUN_AS_ROLE_PREFIX));

        return $isRole ? [$role] : [null];
    }

    /**
     * @return list<string|null>
     */
    private function roleList(string $value): array
    {
        $names = explode(self::LIST_SEPARATOR, $value);
        $names = array_map(mb_trim(...), $names);
        $names = array_filter($names, static fn (string $name): bool => $name !== '');

        return $names === [] ? [null] : array_values($names);
    }

    /**
     * @param list<string> $assignments
     */
    private function assignments(array $assignments): PageAuditIsolationModes
    {
        $values = new PageAuditIsolationModes;
        foreach ($assignments as $assignment) {
            $parts = explode(self::ASSIGNMENT_SEPARATOR, $assignment, 2);
            $name = mb_trim($parts[0]);
            $value = mb_trim($parts[1] ?? '');

            if ($name !== '' && $value !== '') {
                $values = $values->with($name, $value);
            }
        }

        return $values;
    }

    private function contextUrl(): string
    {
        return $this->settings->baseUrl ?? $this->defaultUri();
    }

    private function defaultUri(): string
    {
        $defaultUri = $_SERVER[self::DEFAULT_URI_VARIABLE] ?? $_ENV[self::DEFAULT_URI_VARIABLE] ?? null;
        if (is_string($defaultUri) && $defaultUri !== '') {
            return $defaultUri;
        }

        $context = $this->router->getContext();
        $host = $context->getHost();
        if ($host === '') {
            return '';
        }

        $scheme = $context->getScheme();
        $port = $scheme === 'https' ? $context->getHttpsPort() : $context->getHttpPort();
        $isDefaultPort = (self::DEFAULT_PORTS[$scheme] ?? null) === $port;
        $portSuffix = $isDefaultPort ? '' : ':' . $port;

        return $scheme . '://' . $host . $portSuffix . $context->getBaseUrl();
    }
}
