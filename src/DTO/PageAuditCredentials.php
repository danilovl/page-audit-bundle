<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditCredentials
{
    public function __construct(public ?string $bearerToken = null) {}
}
