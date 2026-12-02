<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;

readonly class PageAuditRouteNameResolver
{
    public const string ANY_FAMILY = '*';

    private const string TOKEN_SEPARATOR = '_';

    private const string KEY_SEPARATOR = '.';

    public function __construct(private PageAuditSettings $settings) {}

    /**
     * @return list<string>
     */
    public function families(string $routeName): array
    {
        $heuristics = $this->settings->heuristics;
        $tokens = explode(self::TOKEN_SEPARATOR, $routeName);
        while ($tokens !== [] && in_array($tokens[0], $heuristics->routeIgnoredTokens, true)) {
            array_shift($tokens);
        }

        $families = [];
        $tokenCount = count($tokens);
        for ($length = $tokenCount; $length > 0; $length--) {
            for ($offset = 0; $offset + $length <= $tokenCount; $offset++) {
                $slice = array_slice($tokens, $offset, $length);
                $actionTokens = array_intersect($slice, $heuristics->routeActionTokens);

                if (count($actionTokens) === count($slice)) {
                    continue;
                }

                $families[] = implode(self::TOKEN_SEPARATOR, $slice);
            }
        }

        return $families;
    }

    public function section(string $routeName): string
    {
        $heuristics = $this->settings->heuristics;
        $tokens = explode(self::TOKEN_SEPARATOR, $routeName);
        foreach ($tokens as $token) {
            $isIgnored = in_array($token, $heuristics->routeIgnoredTokens, true);
            $isAction = in_array($token, $heuristics->routeActionTokens, true);

            if ($token !== '' && !$isIgnored && !$isAction) {
                return $token;
            }
        }

        return $routeName;
    }

    public function familyFromVariable(string $variable): ?string
    {
        $name = preg_replace('~^id(?=[A-Z])|Id$~', '', $variable) ?? $variable;

        if ($name === $variable || $name === '') {
            return null;
        }

        $snake = preg_replace('~(?<!^)[A-Z]~', '_$0', $name) ?? $name;

        return mb_strtolower($snake);
    }

    public function key(string $family, string $variable): string
    {
        return $family . self::KEY_SEPARATOR . $variable;
    }
}
