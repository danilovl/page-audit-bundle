<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Symfony\Component\HttpFoundation\{
    Request,
    Response
};

readonly class PageAuditDeleteAction
{
    private const string IDS_FIELD = 'ids';

    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService
    ) {}

    public function __invoke(Request $request, ?string $id = null): Response
    {
        $this->pageAuditWebService->checkCsrf($request);
        $selectedIds = $request->request->all(self::IDS_FIELD);
        $stringIds = array_filter($selectedIds, is_string(...));
        $runIds = $id === null ? array_values($stringIds) : [$id];
        $deletedIds = $this->pageAuditFacade->deleteRuns($runIds);
        $storage = $this->pageAuditFacade->cleanupCache();

        return $this->pageAuditWebService->deletedResponse($request, $deletedIds, $storage);
    }
}
