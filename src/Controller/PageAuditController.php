<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Controller;

use Danilovl\PageAuditBundle\Action\{
    PageAuditCancelAction,
    PageAuditClearAction,
    PageAuditDeleteAction,
    PageAuditListAction,
    PageAuditPageAction,
    PageAuditResetAction,
    PageAuditResumeAction,
    PageAuditShowAction,
    PageAuditStartAction,
    PageAuditStatusAction,
    PageAuditTickAction
};
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Danilovl\PageAuditBundle\Model\{
    PageAuditReportQuery,
    PageAuditStartForm
};
use Symfony\Component\HttpKernel\Attribute\{
    MapQueryString,
    MapRequestPayload
};
use Symfony\Component\HttpFoundation\{
    JsonResponse,
    RedirectResponse,
    Request,
    Response
};

readonly class PageAuditController
{
    public function __construct(
        private PageAuditListAction $pageAuditListAction,
        private PageAuditShowAction $pageAuditShowAction,
        private PageAuditPageAction $pageAuditPageAction,
        private PageAuditStartAction $pageAuditStartAction,
        private PageAuditCancelAction $pageAuditCancelAction,
        private PageAuditDeleteAction $pageAuditDeleteAction,
        private PageAuditStatusAction $pageAuditStatusAction,
        private PageAuditClearAction $pageAuditClearAction,
        private PageAuditResumeAction $pageAuditResumeAction,
        private PageAuditTickAction $pageAuditTickAction,
        private PageAuditWebService $pageAuditWebService,
        private PageAuditResetAction $pageAuditResetAction
    ) {}

    public function tick(Request $request, string $id): JsonResponse
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditTickAction->__invoke($request, $id);
    }

    public function resume(Request $request, string $id): RedirectResponse
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditResumeAction->__invoke($request, $id);
    }

    public function clear(Request $request): Response
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditClearAction->__invoke($request);
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditResetAction->__invoke($request);
    }

    public function status(string $id): JsonResponse
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditStatusAction->__invoke($id);
    }

    public function list(Request $request): Response
    {
        return $this->pageAuditListAction->__invoke($request);
    }

    public function show(
        string $id,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        PageAuditReportQuery $query = new PageAuditReportQuery
    ): Response {
        return $this->pageAuditShowAction->__invoke($id, $query);
    }

    public function page(string $id, int $index): Response
    {
        return $this->pageAuditPageAction->__invoke($id, $index);
    }

    public function start(
        Request $request,
        #[MapRequestPayload(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)]
        PageAuditStartForm $form = new PageAuditStartForm
    ): RedirectResponse {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditStartAction->__invoke($request, $form);
    }

    public function cancel(Request $request, string $id): RedirectResponse
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditCancelAction->__invoke($request, $id);
    }

    public function delete(Request $request, string $id): Response
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditDeleteAction->__invoke($request, $id);
    }

    public function deleteSelected(Request $request): Response
    {
        $this->pageAuditWebService->denyUnlessGranted();

        return $this->pageAuditDeleteAction->__invoke($request);
    }
}
