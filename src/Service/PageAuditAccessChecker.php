<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditQueueItem,
    PageAuditRun
};
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessMapInterface;
use Throwable;

class PageAuditAccessChecker
{
    private const string ROLE_PREFIX = 'ROLE_';

    private const string LOCALE_PLACEHOLDER = '{_locale}';

    private const string PLACEHOLDER_PATTERN = '~\{(?!_locale\})[^}]+\}~';

    /**
     * @var list<string>|null
     */
    private ?array $knownRoles = null;

    public function __construct(
        private readonly PageAuditUserLocator $pageAuditUserLocator,
        #[Autowire('%kernel.default_locale%')]
        private readonly string $defaultLocale,
        #[Autowire(service: 'security.access_map')]
        private readonly ?AccessMapInterface $accessMap = null
    ) {}

    /**
     * @return list<string>
     */
    public function requiredRoles(PageAuditRun $run, PageAuditQueueItem $item): array
    {
        return $this->requiredRolesForPath($run, $item->url, $item->method);
    }

    /**
     * @return list<string>
     */
    public function requiredRolesForPath(
        PageAuditRun $run,
        string $path,
        string $method
    ): array {
        if ($run->userRoles === [] || $this->accessMap === null) {
            return [];
        }

        $samplePath = preg_replace(self::PLACEHOLDER_PATTERN, '1', $path) ?? $path;
        $samplePath = str_replace(self::LOCALE_PLACEHOLDER, $this->defaultLocale, $samplePath);
        $url = $run->baseUrl . $samplePath;

        try {
            $request = Request::create($url, $method);
            [$attributes] = $this->accessMap->getPatterns($request);
        } catch (Throwable) {
            return [];
        }

        if (!is_array($attributes) || $attributes === []) {
            return [];
        }

        $this->knownRoles ??= $this->pageAuditUserLocator->roles();
        $roles = [];
        foreach ($attributes as $attribute) {
            $isRole = is_string($attribute) && str_starts_with($attribute, self::ROLE_PREFIX);
            $isKnownRole = $isRole && in_array($attribute, $this->knownRoles, true);
            if (!$isKnownRole) {
                return [];
            }

            $isGranted = in_array($attribute, $run->userRoles, true);
            if ($isGranted) {
                return [];
            }

            $roles[] = $attribute;
        }

        return $roles;
    }
}
