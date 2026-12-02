<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\HttpSupport;

use LogicException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class PageAuditWebTestCase extends WebTestCase
{
    use PageAuditFixtureTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->resetEnvironment();
    }

    protected function loginAdmin(): void
    {
        $user = $this->findUser(self::ADMIN_EMAIL);
        $this->client->loginUser($user);
    }

    protected function csrfToken(): string
    {
        $crawler = $this->client->request('GET', '/page-audit/');
        $token = $crawler->filter('#page-audit-start-form input[name="_token"]')->attr('value');
        if ($token === null || $token === '') {
            throw new LogicException('The list page has no CSRF token.');
        }

        return $token;
    }

    /**
     * @return array<mixed>
     */
    protected function jsonResponse(): array
    {
        $content = (string) $this->client->getResponse()->getContent();
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new LogicException('The response is not JSON.');
        }

        return $data;
    }
}
