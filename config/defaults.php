<?php declare(strict_types=1);

return [
    'skip_routes' => [
        '~^_~',
        '~^page_audit_~',
        '~logout~',
        '~(^|_)login(_check)?$~',
        '~(^|_)(generate_token|token_refresh|token_invalidate)$~',
        '~reset_password(_reset)?$~',
        '~^pentatrion_vite_~',
        '~^api_(genid|validation_errors)$~'
    ],
    'delete_routes' => [
        '~(^|_)(delete|remove|destroy|revoke|reset|clear|purge)(_|$)~'
    ],
    'api_path_prefixes' => ['/api/'],
    'parallel_options' => [1, 2, 4, 8, 16],
    'owner_associations' => ['user', 'owner', 'createdBy', 'author'],
    'user' => [
        'identifier_fields' => ['username', 'userIdentifier', 'login', 'email', 'identifier', 'name'],
        'role_fields' => ['roles', 'role'],
        'enabled_fields' => ['enabled', 'isEnabled', 'active', 'isActive'],
        'password_fields' => ['password', 'passwordHash', 'hashedPassword'],
        'service_roles' => ['ROLE_USER', 'ROLE_ALLOWED_TO_SWITCH', 'ROLE_PREVIOUS_ADMIN'],
        'role_pattern' => '~ROLE_[A-Z0-9_]+~'
    ],
    'csrf_headers' => ['X-CSRF-Token', 'X-XSRF-TOKEN'],
    'openapi' => [
        'route_names' => ['app.swagger', 'nelmio_api_doc.swagger', 'api_doc', 'api_openapi'],
        'path_pattern' => '~/(doc|docs|openapi|swagger)(\.json|\.jsonopenapi)?$~'
    ],
    'ajax' => [
        'route_name_pattern' => '~(^ajax_|_ajax$)~',
        'path_pattern' => '~/ajax$~'
    ],
    'route_names' => [
        'ignored_tokens' => ['api', 'get'],
        'action_tokens' => ['show', 'edit', 'new', 'delete', 'list', 'index', 'view', 'detail', 'clone', 'create', 'update', 'page']
    ],
    'html_form_error_pattern' => '~\b(is-invalid|has-error|form-error|field-error|invalid-feedback)\b~',
    'html_form_error_message_pattern' => '~class="[^"]*(?:invalid-feedback|form-error-message|help-block|error-message)[^"]*"[^>]*>(.*?)</(?:div|span|li|p)>~s',
    'twig_encoder_pattern' => '~hash_?ids?|sqids?|(encode|encrypt|obfuscate)_?id|id_?(encode|encrypt|obfuscate)~i',
    'read_write_ignore_table_pattern' => '~^(sessions?|messenger_messages|cache_items|rememberme_token|lock_keys)$~i',
    'worker_transports' => ['async'],
    'worker_transport_exclude_pattern' => '~^(failed|failure|sync)|^scheduler_~i',
    'aws_write_command_pattern' => '~^(Put|Delete|Copy|Create|Upload|Complete|Abort|Restore|Update|Send|Publish|Write|Batch(Write|Delete))~',
    'retry' => [
        'query_statuses' => [400, 422, 500],
        'record_statuses' => [403, 404, 422]
    ],
    'values' => [
        'dates' => [
            '~^(start|from|since|begin|dateFrom|date_from|startDate|start_date)$~i' => '-1 month',
            '~^(end|to|until|till|dateTo|date_to|endDate|end_date)$~i' => 'today',
            '~(^|_)date$|Date$|^day$~' => 'today',
            '~^(deadline|due|dueDate|due_date|expires|expiresAt|expires_at)$~i' => '+1 month'
        ],
        'date_formats' => ['Y-m-d', 'Y-m-d', 'Y-m-d H:i:s', DateTimeInterface::ATOM, 'Y-m-d\TH:i', 'd.m.Y', 'd.m.Y H:i'],
        'formats' => [
            '~(^|_)month$|Month$~' => 'Y-m',
            '~(^|_)year$|Year$~' => 'Y',
            '~(^|_)week$|Week$~' => 'Y-\WW'
        ],
        'numbers' => [
            '~^(page|p)$~i' => '1',
            '~^(limit|perPage|per_page|size|count)$~i' => '20',
            '~^(offset)$~i' => '0'
        ],
        'texts' => [
            '~^(lat|latitude)$~i' => '50.0755',
            '~^(lng|lon|long|longitude)$~i' => '14.4378',
            '~(^|_)e?mail$|Email$~' => 'page-audit-{unique}@example.com',
            '~^(username|login|userName|user_name)$~' => 'page-audit-{unique}',
            '~(^|_)phone$|Phone$~' => '+420123456789',
            '~(^|_)(url|website|link)$|Url$~' => 'https://example.com'
        ],
        'locale_pattern' => '~^(locale|lang|language|_locale)$~i',
        'search_pattern' => '~^(q|query|search|term|keyword|filter)$~i',
        'search_value' => 'a',
        'current_password_pattern' => '~^(current|old)_?password$|^password$~i',
        'new_password_pattern' => '~^(new|plain|repeat|confirm|repeated)_?password|password_?(new|repeat|confirm|confirmation|again)$~i',
        'new_password_suffix' => '-New1',
        'amount_pattern' => '~amount|price|sum|quantity|total|weight|percent|value|count~i',
        'amount_value' => '10',
        'rate_pattern' => '~rate~i',
        'rate_value' => '1',
        'default_text' => 'Page audit'
    ]
];
