<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Command\Input;

use Symfony\Component\Console\Attribute\Option;

class PageAuditRunInput
{
    #[Option(description: 'Username the pages are opened as')]
    public string $user = '';

    #[Option(description: 'Base URL of the application, default is page_audit.base_url, DEFAULT_URI or framework.router.default_uri')]
    public string $baseUrl = '';

    #[Option(description: 'Maximum number of GET pages')]
    public int $maxPages = 0;

    #[Option(description: 'Parallel GET requests, default is page_audit.concurrency')]
    public int $concurrency = 0;

    #[Option(description: 'Key of page_audit.simulation.databases to copy into its sandbox, default is the first copy source')]
    public string $source = '';

    #[Option(description: 'Key of page_audit.simulation.databases to use without copying, or copy:<key> for the last copy of that database')]
    public string $database = '';

    #[Option(description: 'Roles to audit one after another (comma separated), a user with the most related records is chosen for each role')]
    public string $role = '';

    #[Option(description: 'Audit every role one after another')]
    public bool $allRoles = false;

    #[Option(description: 'Isolation mode: auto or manual')]
    public string $isolation = '';

    #[Option(description: 'Key of page_audit.isolation.profiles')]
    public string $envProfile = '';

    /**
     * @var list<string>
     */
    #[Option(description: 'Service mode or address for manual isolation, e.g. --set=messenger=dsn --set=messenger_dsn=amqp://...')]
    public array $set = [];
}
