<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Factory\PageAuditStartRequestFactory;
use Danilovl\PageAuditBundle\Model\PageAuditStartForm;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\{
    RedirectResponse,
    Request
};
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

readonly class PageAuditStartAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService,
        private PageAuditStartRequestFactory $pageAuditStartRequestFactory,
        private Security $security
    ) {}

    public function __invoke(Request $request, PageAuditStartForm $form): RedirectResponse
    {
        $this->pageAuditWebService->checkCsrf($request);
        $user = $this->security->getUser();
        if ($user === null) {
            throw new AccessDeniedHttpException;
        }

        $username = $user->getUserIdentifier();

        try {
            $startRequest = $this->pageAuditStartRequestFactory->fromForm($form, $request, $username);
            $run = $this->pageAuditFacade->start($startRequest);
        } catch (LogicException $exception) {
            $this->pageAuditWebService->addError($request, $exception->getMessage());

            return $this->pageAuditWebService->redirectToRoute('page_audit_list');
        }

        return $this->pageAuditWebService->redirectToRoute('page_audit_show', ['id' => $run->id]);
    }
}
