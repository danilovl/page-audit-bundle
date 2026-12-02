<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Enum;

enum Period: string
{
    case WEEK = 'week';
    case MONTH = 'month';
}
