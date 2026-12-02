<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\DTO\PageAuditRunFilter;
use Danilovl\PageAuditBundle\Enum\{
    PageAuditGrade,
    PageAuditIssueType,
    PageAuditPageType,
    PageAuditSort,
    PageAuditStatusClass,
    PageAuditViewMode
};
use Danilovl\PageAuditBundle\Factory\PageAuditRunFilterFactory;
use Danilovl\PageAuditBundle\Model\PageAuditReportQuery;
use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

readonly class PageAuditShowAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService,
        private PageAuditRunFilterFactory $pageAuditRunFilterFactory
    ) {}

    public function __invoke(string $id, PageAuditReportQuery $query): Response
    {
        $this->pageAuditWebService->denyUnlessGranted();
        $run = $this->pageAuditFacade->getRun($id);
        if ($run === null) {
            throw new NotFoundHttpException;
        }

        $filter = $this->pageAuditRunFilterFactory->fromQuery($query);
        $view = $this->pageAuditFacade->getRunView($run, $filter);
        $settings = $this->pageAuditFacade->getSettings();
        $findings = $this->pageAuditFacade->listFindings($run);
        $coverage = $this->pageAuditFacade->getCoverage($run);

        return $this->pageAuditWebService->render('@PageAudit/show.html.twig', [
            'view' => $view,
            'run' => $run,
            'settings' => $settings,
            'findings' => $findings,
            'coverage' => $coverage,
            'sorts' => PageAuditSort::cases(),
            'grades' => PageAuditGrade::cases(),
            'types' => PageAuditPageType::cases(),
            'statusClasses' => PageAuditStatusClass::cases(),
            'issueTypes' => PageAuditIssueType::cases(),
            'viewModes' => PageAuditViewMode::cases(),
            'perPageOptions' => PageAuditRunFilter::PER_PAGE_OPTIONS,
            'csrfTokenId' => PageAuditConstant::CSRF_TOKEN_ID
        ]);
    }
}
