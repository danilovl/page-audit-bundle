<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Symfony\Component\HttpFoundation\{
    RedirectResponse,
    Request
};
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

readonly class PageAuditResumeAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService
    ) {}

    public function __invoke(Request $request, string $id): RedirectResponse
    {
        $this->pageAuditWebService->checkCsrf($request);
        $run = $this->pageAuditFacade->getRun($id);
        if ($run === null) {
            throw new NotFoundHttpException;
        }

        $settings = $this->pageAuditFacade->getSettings();
        $canResume = $run->canResume($settings->getResumeAfterSeconds($run->isPageDriven()));
        if ($canResume) {
            $this->pageAuditFacade->resume($run);
        }

        return $this->pageAuditWebService->redirectToRoute('page_audit_show', ['id' => $run->id]);
    }
}
