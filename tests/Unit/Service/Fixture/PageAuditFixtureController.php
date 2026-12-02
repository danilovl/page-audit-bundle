<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture;

use Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\Enum\PageAuditFixtureStatus;
use Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\Model\{
    PageAuditFixtureFilter,
    PageAuditFixturePayload
};
use Symfony\Component\HttpFoundation\{
    Request,
    Response
};
use Symfony\Component\HttpKernel\Attribute\{
    MapQueryParameter,
    MapQueryString,
    MapRequestPayload
};

readonly class PageAuditFixtureController
{
    public function __construct(
        private PageAuditFixtureListService $listService,
        private PageAuditFixtureUnusedService $unusedService,
        private string $title = 'Fixture'
    ) {}

    public function list(
        Request $request,
        #[MapQueryParameter]
        int $page = 1,
        #[MapQueryParameter(name: 'state')]
        ?PageAuditFixtureStatus $status = null,
        #[MapQueryString]
        ?PageAuditFixtureFilter $filter = null
    ): Response {
        $sort = $request->query->getString('sort');
        $kind = $request->query->getEnum('kind', PageAuditFixtureStatus::class);
        $content = $this->listService->handle($request);
        $text = $sort . $kind?->value . $content . $page . $status?->value . $filter?->search;

        return new Response($text);
    }

    public function create(#[MapRequestPayload] PageAuditFixturePayload $payload): Response
    {
        return new Response($payload->name);
    }

    public function required(#[MapQueryParameter] string $code): Response
    {
        return new Response($code);
    }

    public function form(Request $request): Response
    {
        $title = $request->request->getString('title');
        $amount = $request->getPayload()->getInt('amount');
        $state = $request->request->getEnum('state', PageAuditFixtureStatus::class);
        $text = $title . $amount . $state?->value;

        return new Response($text);
    }

    public function json(Request $request): Response
    {
        $data = $request->toArray();
        $count = count($data);
        $unused = $this->unusedService->handle($request);
        $text = $count . $unused;

        return new Response($text);
    }

    public function __invoke(): Response
    {
        return new Response($this->title);
    }
}
