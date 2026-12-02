<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Symfony\Component\HttpFoundation\{
    JsonResponse,
    Request
};
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

readonly class PageAuditTickAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService,
        private PageAuditStatusAction $pageAuditStatusAction
    ) {}

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $this->pageAuditWebService->checkCsrf($request);
        $run = $this->pageAuditFacade->getRun($id);
        if ($run === null) {
            throw new NotFoundHttpException;
        }

        $this->pageAuditFacade->tick($run);

        return $this->pageAuditStatusAction->__invoke($id);
    }
}
