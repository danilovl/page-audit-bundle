<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

use RuntimeException;
use Twig\Extension\AbstractExtension;
use Twig\{
    TwigFilter,
    TwigFunction
};

class PageAuditFactoryTwigExtension extends AbstractExtension
{
    /**
     * @param list<TwigFilter> $filters
     * @param list<TwigFunction> $functions
     */
    public function __construct(
        private readonly array $filters = [],
        private readonly array $functions = []
    ) {}

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function getFunctions(): array
    {
        return $this->functions;
    }

    public static function hash(int $id): string
    {
        return 'hash-' . $id;
    }

    public static function same(int $id): string
    {
        return (string) $id;
    }

    public static function empty(int $id): string
    {
        return '';
    }

    public static function fail(int $id): string
    {
        throw new RuntimeException('Encoder failed.');
    }
}
