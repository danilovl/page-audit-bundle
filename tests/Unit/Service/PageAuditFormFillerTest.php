<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditForm,
    PageAuditFormField,
    PageAuditInputFields,
    PageAuditQueueItem,
    PageAuditRequestInputs,
    PageAuditResponse,
    PageAuditScenario,
    PageAuditServerMetrics
};
use Danilovl\PageAuditBundle\Enum\{
    PageAuditPageType,
    PageAuditUrlSource
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditFixtureService,
    PageAuditFormFiller,
    PageAuditParameterResolver,
    PageAuditPlaceholderResolver,
    PageAuditRequestInputScanner,
    PageAuditSandboxService,
    PageAuditScenarioRegistry,
    PageAuditValueGuesser
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditServiceRunTrait,
    PageAuditSettingsTrait
};
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditFormFillerTest extends TestCase
{
    use PageAuditServiceRunTrait;
    use PageAuditSettingsTrait;

    private const string FORM_URL = '/product/new';

    private const string FORM_HTML = <<<'HTML'
        <form method="post" action="/product/new">
            <input name="product[name]" value="" required>
            <select name="product[category]" required><option value="">Choose</option></select>
        </form>
        HTML;

    public function testFillGeneratesRequiredValues(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun(password: 'secret');
        $fields = [
            new PageAuditFormField('_token', 'csrf', 'hidden', false),
            new PageAuditFormField('product[title]', '', 'text', true),
            new PageAuditFormField('product[note]', '', 'text', false),
            new PageAuditFormField('product[price]', '0', 'text', false),
            new PageAuditFormField('user[password]', '', 'password', true)
        ];
        $form = $this->createForm($fields);

        $body = $filler->fill($run, $form, null);

        $expected = '_token=csrf&product%5Btitle%5D=Page%20audit&product%5Bnote%5D=&product%5Bprice%5D=10&user%5Bpassword%5D=secret';
        $this->assertSame($expected, $body);
    }

    public function testFillAvoidsDuplicateOptions(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $fields = [
            new PageAuditFormField('from', '1', 'select', true, ['1', '2']),
            new PageAuditFormField('to', '1', 'select', true, ['1', '2'])
        ];
        $form = $this->createForm($fields);

        $body = $filler->fill($run, $form, null);

        $this->assertSame('from=1&to=2', $body);
    }

    public function testFillAppliesScenario(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun(password: 'secret');
        $fields = [
            new PageAuditFormField('name', 'Old', 'text', false),
            new PageAuditFormField('note', 'Keep', 'text', false)
        ];
        $form = $this->createForm($fields);
        $scenarioForm = [
            'name' => 'New',
            'secret' => '{password}'
        ];
        $scenario = new PageAuditScenario(route: 'product_new', form: $scenarioForm);

        $body = $filler->fill($run, $form, $scenario);

        $this->assertSame('note=Keep&name=New&secret=secret', $body);
    }

    public function testFillWithUnresolvedScenario(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $form = $this->createForm([]);
        $scenario = new PageAuditScenario(route: 'product_new', form: ['owner' => '{user_id}']);

        $body = $filler->fill($run, $form, $scenario);

        $this->assertNull($body);
    }

    public function testFilesUseScenarioPath(): void
    {
        $filler = $this->createFiller();
        $fileField = new PageAuditFormField('upload', '', 'file', true, ['text/csv']);
        $form = new PageAuditForm(
            method: 'POST',
            action: self::FORM_URL,
            fields: [],
            fileFields: [$fileField]
        );
        $scenario = new PageAuditScenario(route: 'product_new', files: ['upload' => '/tmp/file.csv']);

        $files = $filler->files($form, $scenario);

        $this->assertSame(['upload' => '/tmp/file.csv'], $files->values);
    }

    public function testFilesCreateFixture(): void
    {
        $filler = $this->createFiller();
        $fileField = new PageAuditFormField('upload', '', 'file', true, ['text/plain']);
        $form = new PageAuditForm(
            method: 'POST',
            action: self::FORM_URL,
            fields: [],
            fileFields: [$fileField]
        );

        $files = $filler->files($form, null);

        $path = $files->get('upload');
        $this->assertNotNull($path);
        $this->assertFileExists($path);
        $this->assertStringEndsWith('-page-audit.txt', $path);
        unlink($path);
    }

    #[DataProvider('provideIsRejectedCases')]
    public function testIsRejected(
        string $method,
        int $statusCode,
        bool $hasFormErrors,
        bool $expected
    ): void {
        $filler = $this->createFiller();
        $item = $this->createItem(method: $method);
        $response = $this->createResponse($statusCode);
        $formErrors = $hasFormErrors ? ['product.name: Required.'] : [];
        $metrics = $this->createMetrics($formErrors);

        $isRejected = $filler->isRejected($item, $response, $metrics);

        $this->assertSame($expected, $isRejected);
    }

    public function testFixStopsAfterAttempts(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $settings = $this->createSettings();
        $item = $this->createItem(body: 'product%5Bname%5D=Old', fixAttempt: 4);
        $response = $this->createResponse(422);
        $metrics = $this->createMetrics(['product.name: Too short.']);

        $fixedItem = $filler->fix(
            run: $run,
            item: $item,
            response: $response,
            metrics: $metrics,
            settings: $settings,
            formHtml: null
        );

        $this->assertNull($fixedItem);
    }

    public function testFixSkipsServerError(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $settings = $this->createSettings();
        $item = $this->createItem(body: 'product%5Bname%5D=Old');
        $response = $this->createResponse(500);
        $metrics = $this->createMetrics(['product.name: Too short.']);

        $fixedItem = $filler->fix(
            run: $run,
            item: $item,
            response: $response,
            metrics: $metrics,
            settings: $settings,
            formHtml: null
        );

        $this->assertNull($fixedItem);
    }

    public function testFixChangesErrorFields(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $settings = $this->createSettings();
        $item = $this->createItem(body: 'product%5Bname%5D=Old&product%5Bprice%5D=5&_token=t');
        $response = $this->createResponse(422);
        $metrics = $this->createMetrics(['product.name: Too short.']);

        $fixedItem = $filler->fix(
            run: $run,
            item: $item,
            response: $response,
            metrics: $metrics,
            settings: $settings,
            formHtml: null
        );

        $this->assertNotNull($fixedItem);
        $this->assertSame('product%5Bname%5D=Old%202&product%5Bprice%5D=5&_token=t', $fixedItem->body);
        $this->assertSame(1, $fixedItem->fixAttempt);
    }

    public function testFixWithoutFormErrors(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $settings = $this->createSettings();
        $item = $this->createItem(body: 'name=Old');
        $response = $this->createResponse(422);
        $metrics = $this->createMetrics(['global error without path']);

        $fixedItem = $filler->fix(
            run: $run,
            item: $item,
            response: $response,
            metrics: $metrics,
            settings: $settings,
            formHtml: null
        );

        $this->assertNull($fixedItem);
    }

    public function testFixJsonUsesCandidates(): void
    {
        $fields = [
            'status' => ['open', 'closed']
        ];
        $bodyFields = new PageAuditInputFields($fields);
        $inputs = new PageAuditRequestInputs(body: $bodyFields, isJsonBody: true);
        $filler = $this->createFiller($inputs);
        $run = $this->createRun();
        $settings = $this->createSettings();
        $item = $this->createItem(body: '{"status":"open","count":1}', contentType: 'application/json');
        $response = $this->createResponse(422, '{"errors":{"status":["Invalid."]}}');

        $fixedItem = $filler->fix(
            run: $run,
            item: $item,
            response: $response,
            metrics: null,
            settings: $settings,
            formHtml: null
        );

        $this->assertNotNull($fixedItem);
        $this->assertSame('{"status":"closed","count":1}', $fixedItem->body);
    }

    public function testFixJsonClearsUnknownField(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $settings = $this->createSettings();
        $item = $this->createItem(body: '{"items":[{"weird":"x"}]}', contentType: 'application/json');
        $response = $this->createResponse(422, '{"violations":[{"propertyPath":"items[0].weird"}]}');

        $fixedItem = $filler->fix(
            run: $run,
            item: $item,
            response: $response,
            metrics: null,
            settings: $settings,
            formHtml: null
        );

        $this->assertNotNull($fixedItem);
        $this->assertSame('{"items":[{"weird":null}]}', $fixedItem->body);
    }

    public function testFixJsonWithoutErrors(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $settings = $this->createSettings();
        $item = $this->createItem(body: '{"name":"x"}', contentType: 'application/json');
        $response = $this->createResponse(400, '{"message":"Bad request."}');

        $fixedItem = $filler->fix(
            run: $run,
            item: $item,
            response: $response,
            metrics: null,
            settings: $settings,
            formHtml: null
        );

        $this->assertNull($fixedItem);
    }

    public function testMissingChoicesFindsEmptySelect(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $item = $this->createItem(body: 'product%5Bname%5D=x');
        $metricsData = [
            'product.name: Too short.',
            'product.category: Required.',
            'product.tags: Required.'
        ];
        $metrics = $this->createMetrics($metricsData);

        $missing = $filler->missingChoices($run, $item, $metrics, self::FORM_HTML);

        $this->assertSame(['product[category]', 'product[tags]'], $missing);
    }

    public function testMissingChoicesWithoutHtml(): void
    {
        $filler = $this->createFiller();
        $run = $this->createRun();
        $item = $this->createItem(body: 'product%5Bname%5D=x');
        $metrics = $this->createMetrics(['product.category: Required.']);

        $missing = $filler->missingChoices($run, $item, $metrics, null);

        $this->assertSame([], $missing);
    }

    public static function provideIsRejectedCases(): Generator
    {
        yield 'read request' => ['GET', 422, true, false];
        yield 'unprocessable' => ['POST', 422, false, true];
        yield 'bad request' => ['POST', 400, false, true];
        yield 'form errors' => ['POST', 200, true, true];
        yield 'accepted' => ['POST', 302, false, false];
    }

    private function createFiller(?PageAuditRequestInputs $inputs = null): PageAuditFormFiller
    {
        $settings = $this->createSettings();
        $parameterResolver = $this->createStub(PageAuditParameterResolver::class);
        $sandboxService = $this->createStub(PageAuditSandboxService::class);
        $placeholderResolver = new PageAuditPlaceholderResolver($sandboxService);
        $scenarioRegistry = $this->createStub(PageAuditScenarioRegistry::class);
        $valueGuesser = new PageAuditValueGuesser($settings, $parameterResolver, 'en');
        $inputScanner = $this->createStub(PageAuditRequestInputScanner::class);
        $inputScanner->method('scan')->willReturn($inputs ?? new PageAuditRequestInputs);

        return new PageAuditFormFiller(
            pageAuditParameterResolver: $parameterResolver,
            pageAuditPlaceholderResolver: $placeholderResolver,
            pageAuditFixtureService: new PageAuditFixtureService,
            pageAuditScenarioRegistry: $scenarioRegistry,
            pageAuditValueGuesser: $valueGuesser,
            pageAuditRequestInputScanner: $inputScanner
        );
    }

    /**
     * @param list<PageAuditFormField> $fields
     */
    private function createForm(array $fields): PageAuditForm
    {
        return new PageAuditForm(
            method: 'POST',
            action: self::FORM_URL,
            fields: $fields,
            fileFields: []
        );
    }

    private function createItem(
        string $method = 'POST',
        ?string $body = null,
        ?string $contentType = 'application/x-www-form-urlencoded',
        int $fixAttempt = 0
    ): PageAuditQueueItem {
        return new PageAuditQueueItem(
            url: self::FORM_URL,
            route: 'product_new',
            type: PageAuditPageType::PAGE,
            source: PageAuditUrlSource::FORM,
            method: $method,
            body: $body,
            contentType: $contentType,
            fixAttempt: $fixAttempt
        );
    }

    private function createResponse(int $statusCode, string $body = ''): PageAuditResponse
    {
        return new PageAuditResponse(
            statusCode: $statusCode,
            contentType: 'application/json',
            location: null,
            setCookies: [],
            body: $body,
            totalMs: 10.0,
            ttfbMs: 5.0
        );
    }

    /**
     * @param list<string> $formErrors
     */
    private function createMetrics(array $formErrors): PageAuditServerMetrics
    {
        return new PageAuditServerMetrics(
            route: 'product_new',
            controller: null,
            totalMs: 10.0,
            bootMs: 1.0,
            beforeControllerMs: 1.0,
            controllerMs: 5.0,
            memoryPeakBytes: 1_024,
            queryCount: 0,
            queryTimeMs: 0.0,
            queries: [],
            formErrors: $formErrors
        );
    }
}
