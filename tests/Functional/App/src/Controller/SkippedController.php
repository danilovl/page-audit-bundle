<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Controller;

use Danilovl\PageAuditBundle\Attribute\PageAudit;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[PageAudit(skip: true)]
#[Route('/skipped')]
class SkippedController
{
    #[Route('/page', name: 'skipped_page', methods: ['GET'])]
    public function page(): Response
    {
        throw new RuntimeException('A skipped controller must not be opened.');
    }

    #[Route('/action', name: 'skipped_action', methods: ['POST'])]
    public function action(): Response
    {
        throw new RuntimeException('A skipped controller must not be called.');
    }
}
