<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditRun,
    PageAuditScenario
};
use Danilovl\PageAuditBundle\Scenario\{
    PageAuditScenarioContext,
    PageAuditScenarioInterface,
    PageAuditScenarioRequest
};
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

readonly class PageAuditScenarioRunner
{
    public function __construct(
        private PageAuditCollector $pageAuditCollector,
        private PageAuditDatabaseRegistry $pageAuditDatabaseRegistry,
        private PageAuditSignatureService $pageAuditSignatureService,
        private PageAuditFixtureService $pageAuditFixtureService,
        private Connection $connection,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {}

    public function run(PageAuditScenarioInterface $scenario, PageAuditRun $run): ?PageAuditScenario
    {
        $context = new PageAuditScenarioContext(
            route: $scenario->getRoute(),
            username: $run->username,
            userId: $run->userId,
            role: $run->role,
            password: $run->password
        );

        $isSandboxed = $this->enterSandbox($run);
        if (!$isSandboxed) {
            return null;
        }

        try {
            $request = $scenario->create($context);
        } catch (Throwable $exception) {
            $this->logger->error('Page audit scenario failed.', [
                'route' => $context->route,
                'exception' => $exception
            ]);
            $request = null;
        } finally {
            $this->leaveSandbox();
        }

        return $request === null ? null : $this->toScenario($context->route, $request);
    }

    private function enterSandbox(PageAuditRun $run): bool
    {
        $reference = $run->databaseReference;
        $target = $reference === null ? null : $this->pageAuditDatabaseRegistry->resolve($reference);
        if ($target === null || $this->pageAuditCollector->isActive()) {
            return false;
        }

        $isApplicationDriver = $this->pageAuditDatabaseRegistry->isApplicationDriver($target);
        if (!$isApplicationDriver) {
            return false;
        }

        $this->connection->close();
        $this->entityManager->clear();
        $requestId = $this->pageAuditSignatureService->createRequestId();
        $this->pageAuditCollector->start(
            requestId: $requestId,
            requestStartedAt: microtime(true),
            sandboxParams: $target->params,
            username: $run->username,
            isolation: $run->isolation
        );

        return true;
    }

    private function leaveSandbox(): void
    {
        $this->entityManager->clear();
        $this->connection->close();
        $this->pageAuditCollector->stop();
    }

    private function toScenario(string $route, PageAuditScenarioRequest $request): PageAuditScenario
    {
        $files = [];
        foreach ($request->files as $field => $file) {
            $files[$field] = $this->pageAuditFixtureService->createFile($file->name, $file->content);
        }

        return new PageAuditScenario(
            route: $route,
            params: $request->params,
            query: $request->query,
            form: $request->form,
            json: $request->json,
            files: $files,
            isBearer: $request->bearer,
            method: $request->method === null ? null : mb_strtoupper($request->method),
            formId: $request->formId
        );
    }
}
