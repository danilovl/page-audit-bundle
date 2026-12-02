<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Factory\PageAuditTimingFactory;
use Danilovl\PageAuditBundle\Service\PageAuditWebService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

readonly class PageAuditPageAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService,
        private PageAuditTimingFactory $pageAuditTimingFactory
    ) {}

    public function __invoke(string $id, int $index): Response
    {
        $this->pageAuditWebService->denyUnlessGranted();
        $run = $this->pageAuditFacade->getRun($id);
        $page = $run?->pages[$index] ?? null;

        if ($run === null || $page === null) {
            throw new NotFoundHttpException;
        }

        $metrics = $this->pageAuditFacade->getPageMetrics($run, $index);
        $settings = $this->pageAuditFacade->getSettings();
        $timingSegments = $this->pageAuditTimingFactory->create($page, $metrics);
        $timingRows = $this->pageAuditTimingFactory->createRows($page, $metrics);

        return $this->pageAuditWebService->render('@PageAudit/page.html.twig', [
            'run' => $run,
            'page' => $page,
            'metrics' => $metrics,
            'settings' => $settings,
            'timingSegments' => $timingSegments,
            'timingRows' => $timingRows,
            'requestNumber' => $index + 1
        ]);
    }
}
