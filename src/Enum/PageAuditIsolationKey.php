<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Enum;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationExtra;

enum PageAuditIsolationKey: string
{
    case DOCTRINE_CACHE = 'doctrine_cache';
    case ELASTICSEARCH = 'elasticsearch';
    case MESSENGER = 'messenger';
    case MAILER = 'mailer';
    case MERCURE = 'mercure';
    case AWS = 'aws';
    case HTTP = 'http';

    public const string MODE_MEMORY = 'memory';

    public const string MODE_SHARED = 'shared';

    public const string MODE_COPY = 'copy';

    public const string MODE_SANDBOX = 'sandbox';

    public const string MODE_DROP = 'drop';

    public const string MODE_TRANSPORT = 'transport';

    public const string MODE_REAL = 'real';

    public const string MODE_RECORD = 'record';

    public const string MODE_DSN = 'dsn';

    public const string MODE_SIMULATE_WRITES = 'simulate_writes';

    public const string MODE_BLOCK = 'block';

    public const string MODE_ALLOW = 'allow';

    public const string MODE_URL = 'url';

    public const string MODE_ENDPOINT = 'endpoint';

    public const string OPTION_MESSENGER_TRANSPORT = 'messenger_transport';

    public const string OPTION_MAILER_DSN = 'mailer_dsn';

    public const string OPTION_HTTP_ALLOW_HOSTS = 'http_allow_hosts';

    public const string OPTION_HTTP_REWRITE = 'http_rewrite';

    public const string OPTION_DOCTRINE_CACHE_DSN = 'doctrine_cache_dsn';

    public const string OPTION_ELASTICSEARCH_URL = 'elasticsearch_url';

    public const string OPTION_MESSENGER_DSN = 'messenger_dsn';

    public const string OPTION_MERCURE_URL = 'mercure_url';

    public const string OPTION_MERCURE_JWT = 'mercure_jwt';

    public const string OPTION_AWS_ENDPOINT = 'aws_endpoint';

    public const array OPTIONS = [
        self::OPTION_MESSENGER_TRANSPORT,
        self::OPTION_MAILER_DSN,
        self::OPTION_HTTP_ALLOW_HOSTS,
        self::OPTION_HTTP_REWRITE,
        self::OPTION_DOCTRINE_CACHE_DSN,
        self::OPTION_ELASTICSEARCH_URL,
        self::OPTION_MESSENGER_DSN,
        self::OPTION_MERCURE_URL,
        self::OPTION_MERCURE_JWT,
        self::OPTION_AWS_ENDPOINT
    ];

    /**
     * @return list<string>
     */
    public function modes(): array
    {
        return match ($this) {
            self::DOCTRINE_CACHE => [self::MODE_MEMORY, self::MODE_DSN, self::MODE_SHARED],
            self::ELASTICSEARCH => [self::MODE_COPY, self::MODE_URL, self::MODE_SHARED],
            self::MESSENGER => [self::MODE_SANDBOX, self::MODE_DROP, self::MODE_TRANSPORT, self::MODE_DSN, self::MODE_REAL],
            self::MAILER => [self::MODE_RECORD, self::MODE_DSN, self::MODE_REAL],
            self::MERCURE => [self::MODE_RECORD, self::MODE_URL, self::MODE_REAL],
            self::AWS => [self::MODE_SIMULATE_WRITES, self::MODE_BLOCK, self::MODE_ENDPOINT, self::MODE_REAL],
            self::HTTP => [self::MODE_BLOCK, self::MODE_ALLOW]
        };
    }

    /**
     * @return list<PageAuditIsolationExtra>
     */
    public function extras(): array
    {
        return match ($this) {
            self::DOCTRINE_CACHE => [new PageAuditIsolationExtra(self::OPTION_DOCTRINE_CACHE_DSN, self::MODE_DSN, 'redis://redis:6379/15')],
            self::ELASTICSEARCH => [new PageAuditIsolationExtra(self::OPTION_ELASTICSEARCH_URL, self::MODE_URL, 'http://user:password@elasticsearch-test:9200')],
            self::MESSENGER => [
                new PageAuditIsolationExtra(self::OPTION_MESSENGER_TRANSPORT, self::MODE_TRANSPORT, '', true),
                new PageAuditIsolationExtra(self::OPTION_MESSENGER_DSN, self::MODE_DSN, 'amqp://guest:guest@rabbitmq-test:5672/%2f/audit')
            ],
            self::MAILER => [new PageAuditIsolationExtra(self::OPTION_MAILER_DSN, self::MODE_DSN, 'smtp://mailpit:1025')],
            self::MERCURE => [
                new PageAuditIsolationExtra(self::OPTION_MERCURE_URL, self::MODE_URL, 'http://mercure-test/.well-known/mercure'),
                new PageAuditIsolationExtra(self::OPTION_MERCURE_JWT, self::MODE_URL, 'JWT')
            ],
            self::AWS => [new PageAuditIsolationExtra(self::OPTION_AWS_ENDPOINT, self::MODE_ENDPOINT, 'http://minio-test:9000')],
            self::HTTP => [
                new PageAuditIsolationExtra(self::OPTION_HTTP_ALLOW_HOSTS, '*', 'mercure, minio'),
                new PageAuditIsolationExtra(self::OPTION_HTTP_REWRITE, '*', 'api.example.com=mock:8080')
            ]
        };
    }

    public function autoMode(): string
    {
        return $this->modes()[0];
    }

    public function isMode(string $mode): bool
    {
        $modes = $this->modes();

        return in_array($mode, $modes, true);
    }
}
