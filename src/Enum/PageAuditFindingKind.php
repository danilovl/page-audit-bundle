<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

enum PageAuditFindingKind: string
{
    case EXCEPTION = 'exception';
    case HTTP_ERROR = 'http_error';
    case WRITE_ON_READ = 'write_on_read';
    case REPEATED_QUERY = 'repeated_query';
    case SLOW_QUERY = 'slow_query';
    case EXTERNAL_HTTP = 'external_http';
    case NOT_TESTED = 'not_tested';

    public function transKey(): string
    {
        return 'page_audit.finding.' . $this->value;
    }

    public function adviceKey(): string
    {
        return 'page_audit.finding_advice.' . $this->value;
    }

    public function issueType(): PageAuditIssueType
    {
        return match ($this) {
            self::EXCEPTION, self::HTTP_ERROR => PageAuditIssueType::STATUS,
            self::WRITE_ON_READ => PageAuditIssueType::WRITE_ON_READ,
            self::REPEATED_QUERY => PageAuditIssueType::REPEATED_QUERIES,
            self::SLOW_QUERY => PageAuditIssueType::SLOW_QUERY,
            self::EXTERNAL_HTTP => PageAuditIssueType::EXTERNAL_HTTP,
            self::NOT_TESTED => PageAuditIssueType::VALIDATION_FAILED
        };
    }

    public function isSql(): bool
    {
        return match ($this) {
            self::WRITE_ON_READ, self::REPEATED_QUERY, self::SLOW_QUERY => true,
            default => false
        };
    }

    public function order(): int
    {
        $cases = self::cases();
        $index = array_search($this, $cases, true);

        return $index === false ? 0 : $index;
    }
}
