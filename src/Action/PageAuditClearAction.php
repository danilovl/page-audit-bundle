<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Symfony\Component\HttpFoundation\{
    Request,
    Response
};

readonly class PageAuditClearAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService
    ) {}

    public function __invoke(Request $request): Response
    {
        $this->pageAuditWebService->checkCsrf($request);
        $deletedIds = $this->pageAuditFacade->clearFinished();
        $storage = $this->pageAuditFacade->cleanupCache();

        return $this->pageAuditWebService->deletedResponse($request, $deletedIds, $storage);
    }
}
