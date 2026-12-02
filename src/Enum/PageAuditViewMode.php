<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditViewMode: string
{
    case PAGES = 'pages';
    case ROUTES = 'routes';
    case SECTIONS = 'sections';

    public function isGrouped(): bool
    {
        return $this !== self::PAGES;
    }

    public function transKey(): string
    {
        return 'page_audit.view_mode.' . $this->value;
    }
}
