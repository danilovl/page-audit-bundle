<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Symfony\Component\HttpFoundation\{
    RedirectResponse,
    Request
};

readonly class PageAuditResetAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $this->pageAuditWebService->checkCsrf($request);
        $this->pageAuditFacade->resetCache();

        return $this->pageAuditWebService->redirectToRoute('page_audit_list');
    }
}
