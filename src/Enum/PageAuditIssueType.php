<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditIssueType: string
{
    case STATUS = 'status';
    case REQUEST_FAILED = 'request_failed';
    case NO_METRICS = 'no_metrics';
    case SLOW_RESPONSE = 'slow_response';
    case MANY_QUERIES = 'many_queries';
    case REPEATED_QUERIES = 'repeated_queries';
    case SLOW_QUERY = 'slow_query';
    case SLOW_DATABASE = 'slow_database';
    case HIGH_MEMORY = 'high_memory';
    case LARGE_RESPONSE = 'large_response';
    case LARGE_DOM = 'large_dom';
    case VALIDATION_FAILED = 'validation_failed';
    case EXTERNAL_HTTP = 'external_http';
    case WRITE_ON_READ = 'write_on_read';

    public function transKey(): string
    {
        return 'page_audit.issue.' . $this->value;
    }

    public function helpKey(): string
    {
        return 'page_audit.issue_help.' . $this->value;
    }
}
