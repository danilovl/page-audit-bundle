<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\EventListener;

use Danilovl\PageAuditBundle\Service\{
    PageAuditMetricsStorage,
    PageAuditSignatureService
};
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditWebTestCase;

class PageAuditSignedRequestTest extends PageAuditWebTestCase
{
    private const string REQUEST_ID = 'abcdef0123456789abcdef01';

    public function testSignedHeaderLogsInUser(): void
    {
        $signatureService = $this->service(PageAuditSignatureService::class);
        $headerValue = $signatureService->sign(self::REQUEST_ID, null, self::ADMIN_EMAIL);

        $this->client->request('GET', '/page-audit/', [], [], ['HTTP_X_PAGE_AUDIT' => $headerValue]);

        $this->assertResponseIsSuccessful();
        $metricsStorage = $this->service(PageAuditMetricsStorage::class);
        $metrics = $metricsStorage->pull(self::REQUEST_ID);
        $this->assertNotNull($metrics);
        $this->assertSame('page_audit_list', $metrics->route);
    }

    public function testInvalidHeaderDoesNotLogIn(): void
    {
        $this->client->request('GET', '/page-audit/', [], [], ['HTTP_X_PAGE_AUDIT' => 'invalid']);

        $this->assertResponseRedirects('/login');
    }
}
