<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation\Integration;

use Symfony\Component\Mercure\RemoteHubInterface;

readonly class PageAuditMercureRemoteHub extends PageAuditMercureHub implements RemoteHubInterface
{
    public function getUrl(): string
    {
        return $this->hub instanceof RemoteHubInterface ? $this->hub->getUrl() : $this->hub->getPublicUrl();
    }
}
