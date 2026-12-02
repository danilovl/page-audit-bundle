<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\Constant\PageAuditConstant;
use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Danilovl\PageAuditBundle\Factory\PageAuditStartRequestFactory;
use Danilovl\PageAuditBundle\Service\{
    PageAuditOpenApiProvider,
    PageAuditIsolationService,
    PageAuditSandboxService,
    PageAuditScenarioRegistry,
    PageAuditUserLocator,
    PageAuditWebService
};
use Symfony\Component\HttpFoundation\{
    Request,
    Response
};

readonly class PageAuditListAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private PageAuditWebService $pageAuditWebService,
        private PageAuditOpenApiProvider $pageAuditOpenApiProvider,
        private PageAuditScenarioRegistry $pageAuditScenarioRegistry,
        private PageAuditSandboxService $pageAuditSandboxService,
        private PageAuditUserLocator $pageAuditUserLocator,
        private PageAuditIsolationService $pageAuditIsolationService,
        private PageAuditStartRequestFactory $pageAuditStartRequestFactory
    ) {}

    public function __invoke(Request $request): Response
    {
        $this->pageAuditWebService->denyUnlessGranted();
        $storage = $this->pageAuditFacade->cleanupCache();
        $items = $this->pageAuditFacade->listRunItems();
        $settings = $this->pageAuditFacade->getSettings();
        $activeRun = $this->pageAuditFacade->findActiveRun();

        $scenarioCount = $this->pageAuditScenarioRegistry->count();
        $parallelOptions = [...$settings->heuristics->parallelOptions, $settings->concurrency];
        $parallelOptions = array_unique($parallelOptions);
        sort($parallelOptions);
        $databaseStatuses = $this->pageAuditSandboxService->statuses();
        $canCopy = false;
        $existingOptions = $this->pageAuditSandboxService->existingOptions($databaseStatuses);
        $baseUrlOptions = $this->pageAuditStartRequestFactory->baseUrlOptions($request);
        $canUseExisting = false;
        foreach ($databaseStatuses as $databaseStatus) {
            $canCopy = $canCopy || $databaseStatus->canCopy();
        }

        foreach ($existingOptions as $existingOption) {
            $canUseExisting = $canUseExisting || $existingOption->error === null;
        }

        return $this->pageAuditWebService->render('@PageAudit/list.html.twig', [
            'items' => $items,
            'settings' => $settings,
            'baseUrl' => $baseUrlOptions[0] ?? '',
            'baseUrlOptions' => $baseUrlOptions,
            'storage' => $storage,
            'activeRun' => $activeRun,
            'openApiSources' => $this->pageAuditOpenApiProvider->sources(),
            'scenarioCount' => $scenarioCount,
            'databaseStatuses' => $databaseStatuses,
            'existingOptions' => $existingOptions,
            'parallelOptions' => $parallelOptions,
            'canCopy' => $canCopy,
            'canUseExisting' => $canUseExisting,
            'roles' => $this->pageAuditUserLocator->roles(),
            'isolationGroups' => $this->pageAuditIsolationService->groups(),
            'transportNames' => $this->pageAuditIsolationService->transportNames(),
            'isSimulationAvailable' => $databaseStatuses !== [],
            'preflight' => $this->pageAuditFacade->getPreflight(),
            'errorFlash' => PageAuditWebService::ERROR_FLASH,
            'csrfTokenId' => PageAuditConstant::CSRF_TOKEN_ID
        ]);
    }
}
