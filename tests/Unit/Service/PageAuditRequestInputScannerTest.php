<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditRequestInputs;
use Danilovl\PageAuditBundle\Service\{
    PageAuditControllerReflector,
    PageAuditRequestInputScanner
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditServiceRouterTrait;
use PHPUnit\Framework\TestCase;

class PageAuditRequestInputScannerTest extends TestCase
{
    use PageAuditServiceRouterTrait;

    private PageAuditRequestInputScanner $scanner;

    protected function setUp(): void
    {
        $router = $this->createRouter();
        $reflector = new PageAuditControllerReflector($router);
        $this->scanner = new PageAuditRequestInputScanner($reflector);
    }

    public function testQueryParameterAttributes(): void
    {
        $inputs = $this->scanner->scan('fixture_list');

        $pageType = $inputs->type('page');
        $stateCandidates = $inputs->query->candidates('state');
        $this->assertTrue($inputs->query->has('page'));
        $this->assertSame(PageAuditRequestInputs::TYPE_INT, $pageType);
        $this->assertSame(['open', 'closed'], $stateCandidates);
        $this->assertSame([], $inputs->requiredQuery);
        $this->assertFalse($inputs->isJsonBody);
        $this->assertTrue($inputs->body->isEmpty());
    }

    public function testQueryStringObjectFields(): void
    {
        $inputs = $this->scanner->scan('fixture_list');

        $limitType = $inputs->type('limit');
        $statusCandidates = $inputs->query->candidates('status');
        $isSearchNullable = $inputs->isNullable('search');
        $isLimitNullable = $inputs->isNullable('limit');
        $this->assertTrue($inputs->query->has('search'));
        $this->assertSame(PageAuditRequestInputs::TYPE_INT, $limitType);
        $this->assertSame(['open', 'closed'], $statusCandidates);
        $this->assertTrue($isSearchNullable);
        $this->assertFalse($isLimitNullable);
    }

    public function testQueryReadInSource(): void
    {
        $inputs = $this->scanner->scan('fixture_list');

        $sortType = $inputs->type('sort');
        $offsetType = $inputs->type('offset');
        $modeCandidates = $inputs->query->candidates('mode');
        $this->assertTrue($inputs->query->has('sort'));
        $this->assertSame(PageAuditRequestInputs::TYPE_STRING, $sortType);
        $this->assertSame(PageAuditRequestInputs::TYPE_INT, $offsetType);
        $this->assertSame(['open', 'closed'], $modeCandidates);
        $this->assertFalse($inputs->query->has('unused'));
    }

    public function testEnumGetterInController(): void
    {
        $inputs = $this->scanner->scan('fixture_list');

        $kindCandidates = $inputs->query->candidates('kind');
        $this->assertTrue($inputs->query->has('kind'));
        $this->assertSame(['open', 'closed'], $kindCandidates);
    }

    public function testEnumGetterWithoutDependency(): void
    {
        $inputs = $this->scanner->scan('fixture_form');

        $stateCandidates = $inputs->body->candidates('state');
        $this->assertSame(['open', 'closed'], $stateCandidates);
    }

    public function testRequiredQueryParameter(): void
    {
        $inputs = $this->scanner->scan('fixture_required');

        $this->assertSame(['code'], $inputs->requiredQuery);
        $this->assertTrue($inputs->query->has('code'));
    }

    public function testRequestPayloadObject(): void
    {
        $inputs = $this->scanner->scan('fixture_create');

        $bodyNames = array_keys($inputs->body->fields);
        $countType = $inputs->type('count');
        $this->assertSame(['name', 'count'], $bodyNames);
        $this->assertTrue($inputs->isJsonBody);
        $this->assertSame(['count'], $inputs->nullable);
        $this->assertSame(PageAuditRequestInputs::TYPE_INT, $countType);
        $this->assertTrue($inputs->query->isEmpty());
    }

    public function testFormAndPayloadSource(): void
    {
        $inputs = $this->scanner->scan('fixture_form');

        $amountType = $inputs->type('amount');
        $this->assertTrue($inputs->body->has('title'));
        $this->assertTrue($inputs->body->has('amount'));
        $this->assertSame(PageAuditRequestInputs::TYPE_INT, $amountType);
        $this->assertTrue($inputs->isJsonBody);
    }

    public function testJsonBodyWithoutFields(): void
    {
        $inputs = $this->scanner->scan('fixture_json');

        $this->assertTrue($inputs->isJsonBody);
        $this->assertTrue($inputs->body->isEmpty());
        $this->assertTrue($inputs->query->has('unused'));
    }

    public function testUnknownRouteIsEmpty(): void
    {
        $inputs = $this->scanner->scan('unknown');

        $this->assertTrue($inputs->isEmpty());
        $this->assertFalse($inputs->isJsonBody);
    }

    public function testScanIsCached(): void
    {
        $firstInputs = $this->scanner->scan('fixture_create');
        $this->scanner->scan('fixture_list');
        $secondInputs = $this->scanner->scan('fixture_create');

        $this->assertSame($firstInputs, $secondInputs);
    }
}
