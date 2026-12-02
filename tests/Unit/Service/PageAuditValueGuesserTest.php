<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditFormField,
    PageAuditOpenApiParameter,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Service\{
    PageAuditParameterResolver,
    PageAuditValueGuesser
};
use Danilovl\PageAuditBundle\Tests\Unit\Support\{
    PageAuditServiceRunTrait,
    PageAuditSettingsTrait
};
use DateTimeImmutable;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditValueGuesserTest extends TestCase
{
    use PageAuditServiceRunTrait;
    use PageAuditSettingsTrait;

    private PageAuditValueGuesser $guesser;

    protected function setUp(): void
    {
        $this->guesser = $this->createGuesser();
    }

    #[DataProvider('providePasswordValueCases')]
    public function testPasswordValue(string $name, ?string $expected): void
    {
        $run = $this->createRun(password: 'secret');

        $value = $this->guesser->passwordValue($run, $name);

        $this->assertSame($expected, $value);
    }

    public function testNoPasswordWithoutRunPassword(): void
    {
        $run = $this->createRun();

        $value = $this->guesser->passwordValue($run, 'password');

        $this->assertNull($value);
    }

    public function testGuessPrefersPassword(): void
    {
        $run = $this->createRun(password: 'secret');

        $value = $this->guesser->guess($run, 'user[plainPassword]');

        $this->assertSame('secret-New1', $value);
    }

    public function testGuessUsesLearnedValue(): void
    {
        $run = $this->createRun(learnedValues: ['category' => '5']);

        $value = $this->guesser->guess($run, 'filter[categoryId]');

        $this->assertSame('5', $value);
    }

    public function testLearnedValueOutsideCandidates(): void
    {
        $run = $this->createRun(learnedValues: ['status' => 'unknown']);

        $value = $this->guesser->guess($run, 'status', ['open', 'closed']);

        $this->assertSame('open', $value);
    }

    public function testCandidatesRotateByAttempt(): void
    {
        $run = $this->createRun(learnedValues: ['status' => 'open']);

        $firstValue = $this->guesser->guess($run, 'status', ['open', 'closed']);
        $secondValue = $this->guesser->guess(
            run: $run,
            name: 'status',
            candidates: ['open', 'closed'],
            attempt: 1
        );
        $thirdValue = $this->guesser->guess(
            run: $run,
            name: 'status',
            candidates: ['open', 'closed'],
            attempt: 2
        );

        $this->assertSame('open', $firstValue);
        $this->assertSame('closed', $secondValue);
        $this->assertSame('open', $thirdValue);
    }

    public function testGuessUsesOpenApiExample(): void
    {
        $run = $this->createRun();
        $parameter = $this->createOpenApiParameter('sku-1');

        $value = $this->guesser->guess(
            run: $run,
            name: 'sku',
            openApiParameter: $parameter
        );

        $this->assertSame('sku-1', $value);
    }

    public function testOpenApiExampleAfterFirstAttempt(): void
    {
        $run = $this->createRun();
        $parameter = $this->createOpenApiParameter('sku-1');

        $value = $this->guesser->guess(
            run: $run,
            name: 'sku',
            openApiParameter: $parameter,
            attempt: 1
        );

        $this->assertSame('sku-1', $value);
    }

    #[DataProvider('provideGuessByNameCases')]
    public function testGuessByName(string $name, string $expected): void
    {
        $run = $this->createRun();

        $value = $this->guesser->guess($run, $name);

        $this->assertSame($expected, $value);
    }

    public function testGuessTextWithUniqueValue(): void
    {
        $run = $this->createRun();

        $email = $this->guesser->guess($run, 'user[email]');

        $this->assertNotNull($email);
        $this->assertMatchesRegularExpression('~^page-audit-[a-f0-9]{6}@example\.com$~', $email);
    }

    public function testGuessDateByName(): void
    {
        $run = $this->createRun();
        $today = new DateTimeImmutable;
        $expectedFrom = $today->modify('-1 month')->format('Y-m-d');
        $expectedMonth = $today->format('Y-m');

        $dateFrom = $this->guesser->guess($run, 'dateFrom');
        $month = $this->guesser->guess($run, 'filter[month]');

        $this->assertSame($expectedFrom, $dateFrom);
        $this->assertSame($expectedMonth, $month);
    }

    public function testGuessIdFromBaseName(): void
    {
        $parameterResolver = $this->createStub(PageAuditParameterResolver::class);
        $parameterResolver->method('idForName')->willReturnCallback(
            static fn (PageAuditRun $run, string $name, int $offset = 0): ?string => $name === 'product' ? '7' : null
        );
        $guesser = $this->createGuesser($parameterResolver);
        $run = $this->createRun();

        $value = $guesser->guess($run, 'productId');

        $this->assertSame('7', $value);
    }

    public function testUnknownNameIsNull(): void
    {
        $run = $this->createRun();

        $value = $this->guesser->guess($run, 'something');

        $this->assertNull($value);
    }

    #[DataProvider('provideFallbackCases')]
    public function testFallback(
        string $name,
        string $type,
        string $expected
    ): void {
        $value = $this->guesser->fallback($name, $type);

        $this->assertSame($expected, $value);
    }

    #[DataProvider('provideFormValueCases')]
    public function testFormValue(PageAuditFormField $field, string $expected): void
    {
        $value = $this->guesser->formValue($field);

        $this->assertSame($expected, $value);
    }

    public function testFormValueDateTypes(): void
    {
        $today = new DateTimeImmutable;
        $dateField = new PageAuditFormField('event[at]', '', 'date', true);
        $monthField = new PageAuditFormField('event[period]', '', 'month', true);

        $dateValue = $this->guesser->formValue($dateField);
        $monthValue = $this->guesser->formValue($monthField);

        $expectedDate = $today->format('Y-m-d');
        $expectedMonth = $today->format('Y-m');
        $this->assertSame($expectedDate, $dateValue);
        $this->assertSame($expectedMonth, $monthValue);
    }

    #[DataProvider('provideIsZeroAmountCases')]
    public function testIsZeroAmount(
        string $name,
        string $value,
        bool $expected
    ): void {
        $field = new PageAuditFormField($name, $value, 'text', false);

        $isZero = $this->guesser->isZeroAmount($field);

        $this->assertSame($expected, $isZero);
    }

    public function testAmountValueForRate(): void
    {
        $rateValue = $this->guesser->amountValue('exchangeRate');
        $amountValue = $this->guesser->amountValue('price');

        $this->assertSame('1', $rateValue);
        $this->assertSame('10', $amountValue);
    }

    public function testNextDateValueCyclesFormats(): void
    {
        $today = new DateTimeImmutable('today');
        $date = $today->format('Y-m-d');
        $dateTime = $today->format('Y-m-d H:i:s');
        $lastValue = $today->format('d.m.Y H:i');

        $first = $this->guesser->nextDateValue('date', 'unknown');
        $second = $this->guesser->nextDateValue('date', $date);
        $last = $this->guesser->nextDateValue('date', $lastValue);

        $this->assertSame($date, $first);
        $this->assertSame($dateTime, $second);
        $this->assertNull($last);
    }

    public function testNextDateValueForOtherName(): void
    {
        $value = $this->guesser->nextDateValue('title', 'x');

        $this->assertNull($value);
    }

    public function testDateValueUsesAttemptFormat(): void
    {
        $today = new DateTimeImmutable('today');
        $expected = $today->format('d.m.Y');

        $value = $this->guesser->dateValue('form[date]', 5);

        $this->assertSame($expected, $value);
    }

    public static function providePasswordValueCases(): Generator
    {
        yield 'current' => ['current_password', 'secret'];
        yield 'plain password' => ['password', 'secret'];
        yield 'new' => ['newPassword', 'secret-New1'];
        yield 'repeat' => ['password_repeat', 'secret-New1'];
        yield 'other' => ['title', null];
    }

    public static function provideGuessByNameCases(): Generator
    {
        yield 'page' => ['page', '1'];
        yield 'limit' => ['filter[limit]', '20'];
        yield 'offset' => ['offset', '0'];
        yield 'locale' => ['_locale', 'cs'];
        yield 'search' => ['q', 'a'];
        yield 'latitude' => ['lat', '50.0755'];
        yield 'phone' => ['contact[phone]', '+420123456789'];
        yield 'url' => ['website', 'https://example.com'];
    }

    public static function provideFallbackCases(): Generator
    {
        yield 'known name' => ['page', 'string', '1'];
        yield 'number' => ['unknown', 'integer', '1'];
        yield 'bool' => ['flag', 'bool', '1'];
        yield 'text' => ['unknown', 'string', 'Page audit'];
        yield 'no type' => ['unknown', '', 'Page audit'];
    }

    public static function provideFormValueCases(): Generator
    {
        $options = new PageAuditFormField('form[category]', '', 'select', true, ['3', '4']);
        yield 'first option' => [$options, '3'];

        $email = new PageAuditFormField('form[contact]', '', 'email', true);
        yield 'email' => [$email, 'page-audit@example.com'];

        $number = new PageAuditFormField('form[price]', '', 'number', true);
        yield 'number amount' => [$number, '10'];

        $rate = new PageAuditFormField('form[rate]', '', 'number', true);
        yield 'number rate' => [$rate, '1'];

        $amountText = new PageAuditFormField('form[total]', '', 'text', true);
        yield 'text amount' => [$amountText, '10'];

        $text = new PageAuditFormField('form[title]', '', 'text', true);
        yield 'text' => [$text, 'Page audit'];

        $namedText = new PageAuditFormField('form[page]', '', 'text', true);
        yield 'named text' => [$namedText, '1'];

        $time = new PageAuditFormField('form[at]', '', 'time', true);
        yield 'time' => [$time, '12:00'];

        $color = new PageAuditFormField('form[color]', '', 'color', true);
        yield 'color' => [$color, '#336699'];

        $password = new PageAuditFormField('form[secret]', '', 'password', true);
        yield 'password' => [$password, 'PageAudit-123'];
    }

    public static function provideIsZeroAmountCases(): Generator
    {
        yield 'zero price' => ['form[price]', '0', true];
        yield 'zero decimal' => ['form[amount]', '0,00', true];
        yield 'non zero' => ['form[price]', '10', false];
        yield 'zero text' => ['form[title]', '0', false];
    }

    private function createGuesser(?PageAuditParameterResolver $parameterResolver = null): PageAuditValueGuesser
    {
        $settings = $this->createSettings();
        $parameterResolver ??= $this->createStub(PageAuditParameterResolver::class);

        return new PageAuditValueGuesser($settings, $parameterResolver, 'cs');
    }

    private function createOpenApiParameter(string $example): PageAuditOpenApiParameter
    {
        return new PageAuditOpenApiParameter(
            name: 'sku',
            in: 'query',
            isRequired: true,
            example: $example,
            enum: [],
            type: 'string',
            format: ''
        );
    }
}
