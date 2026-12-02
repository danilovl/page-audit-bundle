<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Action;

use Danilovl\PageAuditBundle\DTO\Api\PageAuditStatusApiResponse;
use Danilovl\PageAuditBundle\Facade\PageAuditFacade;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class PageAuditStatusAction
{
    public function __construct(
        private PageAuditFacade $pageAuditFacade,
        private TranslatorInterface $translator
    ) {}

    public function __invoke(string $id): JsonResponse
    {
        $run = $this->pageAuditFacade->getRun($id);
        if ($run === null) {
            throw new NotFoundHttpException;
        }

        $settings = $this->pageAuditFacade->getSettings();
        $canResume = $run->canResume($settings->getResumeAfterSeconds($run->isPageDriven()));
        $pageCount = $run->getPageCount();
        $queueCount = $run->getQueueCount();
        $doneCount = $run->getDoneCount();
        $totalCount = $run->getTotalCount();
        $progressText = $this->translator->trans('page_audit.progress', ['%done%' => $doneCount, '%total%' => $totalCount]);
        $processedText = $doneCount . ' / ' . $totalCount;
        $durationSeconds = $run->getDurationSeconds();
        $durationText = $durationSeconds === null ? '—' : $durationSeconds . ' s';
        $response = new PageAuditStatusApiResponse(
            id: $run->id,
            status: $run->status->value,
            statusLabel: $this->translator->trans($run->status->transKey()),
            statusTone: $run->status->tone(),
            isActive: $run->status->isActive(),
            driver: $run->driver->value,
            phaseLabel: $this->translator->trans($run->phase->transKey()),
            progress: $run->getProgress(),
            progressText: $progressText,
            processedText: $processedText,
            durationText: $durationText,
            pageCount: $pageCount,
            queueCount: $queueCount,
            durationSeconds: $durationSeconds,
            canResume: $canResume
        );

        return new JsonResponse($response);
    }
}
