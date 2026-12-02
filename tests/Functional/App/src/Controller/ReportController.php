<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Controller;

use Danilovl\PageAuditBundle\Tests\App\Entity\Category;
use Danilovl\PageAuditBundle\Tests\App\Enum\Period;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{
    Request,
    Response
};
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class ReportController extends AbstractController
{
    #[Route('/report', name: 'report', methods: ['GET'])]
    public function report(Request $request): Response
    {
        $from = $request->query->getString('from');
        $to = $request->query->getString('to');

        if ($from === '' || $to === '') {
            return new Response('from and to are required.', Response::HTTP_BAD_REQUEST);
        }

        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);

        $html = '<html><body>Report ' . $start->format('Y-m-d') . ' - ' . $end->format('Y-m-d') . '</body></html>';

        return new Response($html);
    }

    #[Route('/report/category/{id}', name: 'report_category', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function category(Category $category, #[MapQueryParameter] Period $period): Response
    {
        $html = '<html><body>' . $category->getName() . ' ' . $period->value . '</body></html>';

        return new Response($html);
    }
}
