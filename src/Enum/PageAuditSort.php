<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditSort: string
{
    case GRADE = 'grade';
    case TIME = 'time';
    case SERVER_TIME = 'server_time';
    case QUERIES = 'queries';
    case REPEATED = 'repeated';
    case QUERY_TIME = 'query_time';
    case MEMORY = 'memory';
    case SIZE = 'size';
    case URL = 'url';
    case ORDER = 'order';
}
