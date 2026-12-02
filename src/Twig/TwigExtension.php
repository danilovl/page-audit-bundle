<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Twig;

use Danilovl\PageAuditBundle\Helper\{
    PageAuditFormatHelper,
    PageAuditSqlHelper
};
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\{
    AbstractExtension,
    GlobalsInterface
};
use Symfony\Component\Asset\Packages;
use Twig\{
    TwigFilter,
    TwigFunction
};

class TwigExtension extends AbstractExtension implements GlobalsInterface
{
    private const string ASSET_DIRECTORY = 'bundles/pageaudit/';

    public function __construct(
        private readonly Packages $packages,
        #[Autowire('%page_audit.layout%')]
        private readonly string $layout
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('page_audit_asset', $this->asset(...))
        ];
    }

    public function asset(string $file): string
    {
        $publicPath = dirname(__DIR__, 2) . '/public/' . $file;
        $assetPath = self::ASSET_DIRECTORY . $file;
        $url = $this->packages->getUrl($assetPath);
        $modifiedAt = is_file($publicPath) ? filemtime($publicPath) : false;

        return $modifiedAt === false ? $url : $url . '?v=' . $modifiedAt;
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('page_audit_bytes', PageAuditFormatHelper::bytes(...)),
            new TwigFilter('page_audit_ms', PageAuditFormatHelper::milliseconds(...)),
            new TwigFilter('page_audit_sql', PageAuditSqlHelper::highlight(...), [
                'is_safe' => ['html']
            ])
        ];
    }

    public function getGlobals(): array
    {
        return [
            'page_audit_layout' => $this->layout
        ];
    }
}
