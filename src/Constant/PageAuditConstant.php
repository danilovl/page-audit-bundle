<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Constant;

class PageAuditConstant
{
    public const string HEADER = 'X-Page-Audit';

    public const string CSRF_TOKEN_ID = 'page_audit';

    public const string CACHE_RUN_PREFIX = 'page_audit_run_';

    public const string CACHE_PAGE_PREFIX = 'page_audit_page_';

    public const string CACHE_METRICS_PREFIX = 'page_audit_metrics_';

    public const string CACHE_CANCEL_PREFIX = 'page_audit_cancel_';

    public const string CACHE_LEASE_PREFIX = 'page_audit_lease_';

    public const string CACHE_SANDBOX_OWNER_PREFIX = 'page_audit_sandbox_owner_';

    public const string CACHE_OPENAPI_PREFIX = 'page_audit_openapi_';

    public const string CACHE_FINDINGS_PREFIX = 'page_audit_findings_';

    public const array CACHE_LEGACY_FINDINGS_PREFIXES = ['page_audit_findings_v1_', 'page_audit_findings_v2_'];

    public const string CACHE_REGISTRY = 'page_audit_registry';

    public const string CACHE_RUN_LIST = 'page_audit_runs';

    public const string CACHE_WORKER_PREFIX = 'page_audit_worker_';

    public const string CACHE_PROBE_KEY = 'page_audit_probe';

    public const int METRICS_TTL = 600;
}
