<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Http;

use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;

class PageAuditAccessTest extends PageAuditWebTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/page-audit/');

        $this->assertResponseRedirects('/login');
    }

    #[DataProvider('provideUserWithoutRoleIsDeniedCases')]
    public function testUserWithoutRoleIsDenied(string $method, string $path): void
    {
        $run = $this->createRun();
        $user = $this->findUser(self::USER_EMAIL);
        $this->client->loginUser($user);
        $url = str_replace('{id}', $run->id, $path);

        $this->client->request($method, $url);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testAdminOpensList(): void
    {
        $this->loginAdmin();

        $this->client->request('GET', '/page-audit/');

        $this->assertResponseIsSuccessful();
    }

    public static function provideUserWithoutRoleIsDeniedCases(): Generator
    {
        yield 'list' => ['GET', '/page-audit/'];
        yield 'report' => ['GET', '/page-audit/{id}'];
        yield 'request' => ['GET', '/page-audit/{id}/pages/0'];
        yield 'status' => ['GET', '/page-audit/{id}/status'];
        yield 'start' => ['POST', '/page-audit/start'];
        yield 'delete' => ['POST', '/page-audit/{id}/delete'];
        yield 'clear' => ['POST', '/page-audit/clear'];
        yield 'reset' => ['POST', '/page-audit/reset'];
        yield 'tick' => ['POST', '/page-audit/{id}/tick'];
    }
}
