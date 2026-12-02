<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Factory;

use Danilovl\PageAuditBundle\Command\Input\PageAuditRunInput;
use Danilovl\PageAuditBundle\Factory\PageAuditStartRequestFactory;
use Danilovl\PageAuditBundle\Model\PageAuditStartForm;
use Danilovl\PageAuditBundle\Service\PageAuditUserLocator;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditSettingsTrait;
use Generator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\{
    RequestContext,
    RouterInterface
};

class PageAuditStartRequestFactoryTest extends TestCase
{
    use PageAuditSettingsTrait;

    private const string DEFAULT_URI = 'DEFAULT_URI';

    private mixed $serverDefaultUri = null;

    private mixed $envDefaultUri = null;

    protected function setUp(): void
    {
        $this->serverDefaultUri = $_SERVER[self::DEFAULT_URI] ?? null;
        $this->envDefaultUri = $_ENV[self::DEFAULT_URI] ?? null;
        unset($_SERVER[self::DEFAULT_URI], $_ENV[self::DEFAULT_URI]);
    }

    protected function tearDown(): void
    {
        unset($_SERVER[self::DEFAULT_URI], $_ENV[self::DEFAULT_URI]);

        if ($this->serverDefaultUri !== null) {
            $_SERVER[self::DEFAULT_URI] = $this->serverDefaultUri;
        }

        if ($this->envDefaultUri !== null) {
            $_ENV[self::DEFAULT_URI] = $this->envDefaultUri;
        }
    }

    public function testConsoleNeedsUserOrRole(): void
    {
        $factory = $this->createFactory();
        $input = new PageAuditRunInput;
        $input->baseUrl = 'http://localhost';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Option --user, --role or --all-roles is required.');

        $factory->fromConsole($input);
    }

    public function testConsoleNeedsBaseUrl(): void
    {
        $factory = $this->createFactory();
        $input = new PageAuditRunInput;
        $input->user = 'admin';

        $this->expectException(InvalidArgumentException::class);

        $factory->fromConsole($input);
    }

    public function testConsoleDefaults(): void
    {
        $factory = $this->createFactory();
        $input = new PageAuditRunInput;
        $input->user = 'admin';
        $input->baseUrl = 'http://app.test';

        $request = $factory->fromConsole($input);

        $this->assertSame('admin', $request->username);
        $this->assertSame('http://app.test', $request->baseUrl);
        $this->assertSame([null], $request->roles);
        $this->assertNull($request->maxPages);
        $this->assertNull($request->concurrency);
        $this->assertNull($request->databaseChoice->copyKey);
        $this->assertNull($request->databaseChoice->existingReference);
        $this->assertNull($request->isolationChoice->mode);
        $this->assertNull($request->isolationChoice->profile);
        $this->assertTrue($request->isolationChoice->overrides->isEmpty());
    }

    public function testConsoleOptionsAreMapped(): void
    {
        $factory = $this->createFactory();
        $input = new PageAuditRunInput;
        $input->role = ' ROLE_ADMIN , ,ROLE_EDITOR';
        $input->baseUrl = 'http://app.test';
        $input->maxPages = 50;
        $input->concurrency = 4;
        $input->source = 'main';
        $input->isolation = 'manual';
        $input->envProfile = 'staging';
        $input->set = [
            'messenger = memory',
            'mailer',
            '=value',
            'cache=',
            'dsn=amqp://a=b'
        ];

        $request = $factory->fromConsole($input);

        $this->assertSame('', $request->username);
        $this->assertSame(['ROLE_ADMIN', 'ROLE_EDITOR'], $request->roles);
        $this->assertSame(50, $request->maxPages);
        $this->assertSame(4, $request->concurrency);
        $this->assertSame('main', $request->databaseChoice->copyKey);
        $this->assertSame('manual', $request->isolationChoice->mode);
        $this->assertSame('staging', $request->isolationChoice->profile);
        $expectedOverrides = [
            'messenger' => 'memory',
            'dsn' => 'amqp://a=b'
        ];
        $this->assertSame($expectedOverrides, $request->isolationChoice->overrides->values);
    }

    #[DataProvider('provideConsoleDatabaseCases')]
    public function testConsoleDatabase(string $database, string $expected): void
    {
        $factory = $this->createFactory();
        $input = new PageAuditRunInput;
        $input->user = 'admin';
        $input->baseUrl = 'http://app.test';
        $input->database = $database;

        $request = $factory->fromConsole($input);

        $this->assertSame($expected, $request->databaseChoice->existingReference);
    }

    public function testConsoleAllRoles(): void
    {
        $factory = $this->createFactory(roles: ['ROLE_ADMIN', 'ROLE_USER']);
        $input = new PageAuditRunInput;
        $input->allRoles = true;
        $input->role = 'ROLE_IGNORED';
        $input->baseUrl = 'http://app.test';

        $request = $factory->fromConsole($input);

        $this->assertSame(['ROLE_ADMIN', 'ROLE_USER'], $request->roles);
    }

    public function testConsoleBaseUrlFromSettings(): void
    {
        $factory = $this->createFactory(config: ['base_url' => 'https://configured.test']);
        $input = new PageAuditRunInput;
        $input->user = 'admin';

        $request = $factory->fromConsole($input);

        $this->assertSame('https://configured.test', $request->baseUrl);
    }

    public function testConsoleBaseUrlFromEnvironment(): void
    {
        $_SERVER[self::DEFAULT_URI] = 'https://env.test';
        $factory = $this->createFactory(host: 'router.test');
        $input = new PageAuditRunInput;
        $input->user = 'admin';

        $request = $factory->fromConsole($input);

        $this->assertSame('https://env.test', $request->baseUrl);
    }

    #[DataProvider('provideConsoleRouterUrlCases')]
    public function testConsoleRouterUrl(
        string $scheme,
        int $httpPort,
        int $httpsPort,
        string $expected
    ): void {
        $factory = $this->createFactory(
            host: 'router.test',
            scheme: $scheme,
            httpPort: $httpPort,
            httpsPort: $httpsPort
        );
        $input = new PageAuditRunInput;
        $input->user = 'admin';

        $request = $factory->fromConsole($input);

        $this->assertSame($expected, $request->baseUrl);
    }

    public function testFormDefaults(): void
    {
        $factory = $this->createFactory();
        $form = new PageAuditStartForm;
        $httpRequest = Request::create('http://localhost:8000/page-audit/start');

        $request = $factory->fromForm($form, $httpRequest, 'admin');

        $this->assertSame('admin', $request->username);
        $this->assertSame('http://localhost:8000', $request->baseUrl);
        $this->assertSame([null], $request->roles);
        $this->assertNull($request->concurrency);
        $this->assertNull($request->maxPages);
        $this->assertNull($request->databaseChoice->copyKey);
        $this->assertNull($request->databaseChoice->existingReference);
        $this->assertNull($request->isolationChoice->mode);
        $this->assertNull($request->isolationChoice->profile);
    }

    public function testFormValuesAreMapped(): void
    {
        $factory = $this->createFactory(config: ['base_url' => 'https://configured.test']);
        $form = new PageAuditStartForm(
            databaseMode: 'copy',
            sourceDatabase: 'main',
            existingDatabase: 'db:main',
            runAs: 'role:ROLE_EDITOR',
            concurrency: 100,
            isolationMode: 'manual',
            isolationProfile: 'staging',
            isolation: [
                'messenger' => 'memory',
                'mailer' => ''
            ]
        );
        $httpRequest = Request::create('http://localhost/page-audit/start');

        $request = $factory->fromForm($form, $httpRequest, 'admin');

        $this->assertSame('https://configured.test', $request->baseUrl);
        $this->assertSame(['ROLE_EDITOR'], $request->roles);
        $this->assertSame(64, $request->concurrency);
        $this->assertSame('main', $request->databaseChoice->copyKey);
        $this->assertNull($request->databaseChoice->existingReference);
        $this->assertSame('manual', $request->isolationChoice->mode);
        $this->assertSame('staging', $request->isolationChoice->profile);
        $this->assertSame(['messenger' => 'memory'], $request->isolationChoice->overrides->values);
    }

    public function testFormExistingDatabase(): void
    {
        $factory = $this->createFactory(roles: ['ROLE_ADMIN']);
        $form = new PageAuditStartForm(
            databaseMode: 'existing',
            sourceDatabase: 'main',
            existingDatabase: 'copy:main',
            runAs: 'all',
            concurrency: 8
        );
        $httpRequest = Request::create('http://localhost/page-audit/start');

        $request = $factory->fromForm($form, $httpRequest, 'admin');

        $this->assertNull($request->databaseChoice->copyKey);
        $this->assertSame('copy:main', $request->databaseChoice->existingReference);
        $this->assertSame(['ROLE_ADMIN'], $request->roles);
        $this->assertSame(8, $request->concurrency);
    }

    public function testFormExistingWithoutReference(): void
    {
        $factory = $this->createFactory();
        $form = new PageAuditStartForm(databaseMode: 'existing', sourceDatabase: 'main');
        $httpRequest = Request::create('http://localhost/page-audit/start');

        $request = $factory->fromForm($form, $httpRequest, 'admin');

        $this->assertSame('main', $request->databaseChoice->copyKey);
        $this->assertNull($request->databaseChoice->existingReference);
    }

    public function testFormBaseUrlFromList(): void
    {
        $config = [
            'base_urls' => ['http://nginx/']
        ];
        $factory = $this->createFactory(config: $config);
        $form = new PageAuditStartForm(baseUrl: 'http://nginx');
        $httpRequest = Request::create('http://localhost/page-audit/start');

        $request = $factory->fromForm($form, $httpRequest, 'admin');

        $this->assertSame('http://nginx', $request->baseUrl);
    }

    public function testFormCustomBaseUrl(): void
    {
        $factory = $this->createFactory();
        $form = new PageAuditStartForm(baseUrl: 'http://app.docker:8080/');
        $httpRequest = Request::create('http://localhost/page-audit/start');

        $request = $factory->fromForm($form, $httpRequest, 'admin');

        $this->assertSame('http://app.docker:8080', $request->baseUrl);
    }

    public function testFormEmptyBaseUrl(): void
    {
        $factory = $this->createFactory();
        $form = new PageAuditStartForm(baseUrl: ' ');
        $httpRequest = Request::create('http://localhost/page-audit/start');

        $request = $factory->fromForm($form, $httpRequest, 'admin');

        $this->assertSame('http://localhost', $request->baseUrl);
    }

    #[DataProvider('provideFormInvalidBaseUrlCases')]
    public function testFormInvalidBaseUrl(string $baseUrl): void
    {
        $factory = $this->createFactory();
        $form = new PageAuditStartForm(baseUrl: $baseUrl);
        $httpRequest = Request::create('http://localhost/page-audit/start');

        $this->expectException(InvalidArgumentException::class);

        $factory->fromForm($form, $httpRequest, 'admin');
    }

    public function testConsoleInvalidBaseUrl(): void
    {
        $factory = $this->createFactory();
        $input = new PageAuditRunInput;
        $input->user = 'admin';
        $input->baseUrl = 'nginx';

        $this->expectException(InvalidArgumentException::class);

        $factory->fromConsole($input);
    }

    public function testBaseUrlOptions(): void
    {
        $_SERVER[self::DEFAULT_URI] = 'http://default.test/';
        $config = [
            'base_url' => 'https://configured.test',
            'base_urls' => ['http://nginx', 'https://configured.test/']
        ];
        $factory = $this->createFactory(config: $config);
        $httpRequest = Request::create('http://localhost:8000/page-audit/');

        $options = $factory->baseUrlOptions($httpRequest);

        $expectedUrls = [
            'https://configured.test',
            'http://localhost:8000',
            'http://default.test',
            'http://nginx'
        ];
        $this->assertSame($expectedUrls, $options);
    }

    public static function provideFormInvalidBaseUrlCases(): Generator
    {
        yield 'no scheme' => ['nginx'];
        yield 'query' => ['http://nginx/app?debug=1'];
        yield 'fragment' => ['http://nginx/#top'];
        yield 'credentials' => ['http://user:secret@nginx'];
        yield 'other scheme' => ['ftp://nginx'];
        yield 'script' => ['javascript:alert(1)'];
    }

    public static function provideConsoleDatabaseCases(): Generator
    {
        yield 'plain key' => ['main', 'db:main'];
        yield 'copy reference' => ['copy:main', 'copy:main'];
        yield 'database reference' => ['db:other', 'db:other'];
    }

    public static function provideConsoleRouterUrlCases(): Generator
    {
        yield 'default http port' => ['http', 80, 443, 'http://router.test/app'];
        yield 'custom http port' => ['http', 8_080, 443, 'http://router.test:8080/app'];
        yield 'default https port' => ['https', 80, 443, 'https://router.test/app'];
        yield 'custom https port' => ['https', 80, 8_443, 'https://router.test:8443/app'];
    }

    /**
     * @param list<string> $roles
     * @param array<string, mixed> $config
     */
    private function createFactory(
        array $roles = [],
        array $config = [],
        string $host = '',
        string $scheme = 'http',
        int $httpPort = 80,
        int $httpsPort = 443
    ): PageAuditStartRequestFactory {
        $settings = $this->createSettings($config);
        $userLocator = $this->createStub(PageAuditUserLocator::class);
        $userLocator->method('roles')
            ->willReturn($roles);

        $context = new RequestContext(
            baseUrl: '/app',
            host: $host,
            scheme: $scheme,
            httpPort: $httpPort,
            httpsPort: $httpsPort
        );
        $router = $this->createStub(RouterInterface::class);
        $router->method('getContext')
            ->willReturn($context);

        return new PageAuditStartRequestFactory($settings, $userLocator, $router);
    }
}
