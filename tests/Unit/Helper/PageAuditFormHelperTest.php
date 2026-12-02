<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Helper;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditForm,
    PageAuditFormField
};
use Danilovl\PageAuditBundle\Helper\PageAuditFormHelper;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageAuditFormHelperTest extends TestCase
{
    private const string PAGE_URL = '/products/new';

    public function testFormsSkipGetWithoutId(): void
    {
        $html = '<form method="get" action="/search"><input name="q"></form><form action="/filter"><input name="f"></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $this->assertSame([], $forms);
    }

    public function testFormsKeepGetWithId(): void
    {
        $html = '<form id="search" method="get"><input name="q" value="milk"></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $this->assertCount(1, $forms);
        $form = $forms[0];
        $this->assertSame('GET', $form->method);
        $this->assertSame(self::PAGE_URL, $form->action);
        $this->assertSame('search', $form->id);
        $this->assertSame(['q' => 'milk'], $this->fieldValues($form));
    }

    public function testFormsReadPostAction(): void
    {
        $html = '<form method="post" action="/save?a=1&amp;b=2"><input name="title" value="x" required></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $this->assertCount(1, $forms);
        $form = $forms[0];
        $this->assertSame('POST', $form->method);
        $this->assertSame('/save?a=1&b=2', $form->action);
        $this->assertNull($form->id);
        $field = $form->fields[0];
        $this->assertSame('title', $field->name);
        $this->assertSame('x', $field->value);
        $this->assertSame('text', $field->type);
        $this->assertTrue($field->isRequired);
    }

    public function testFormsEmptyActionUsesPage(): void
    {
        $forms = PageAuditFormHelper::forms('<form method="POST" action=""></form>', self::PAGE_URL);

        $this->assertCount(1, $forms);
        $this->assertSame(self::PAGE_URL, $forms[0]->action);
        $this->assertSame([], $forms[0]->fields);
    }

    public function testFormsSkipUnnamedAndDisabled(): void
    {
        $html = '<form method="post"><input value="a"><input name="" value="b"><input name="off" value="c" disabled><input name="on" value="d"></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $this->assertSame(['on' => 'd'], $this->fieldValues($forms[0]));
    }

    public function testFormsKeepOnlyFirstSubmit(): void
    {
        $html = '<form method="post"><input type="reset" name="reset"><button name="save" value="1">Save</button><input type="submit" name="next" value="2"><button type="button" name="extra">X</button></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $fields = $forms[0]->fields;
        $this->assertCount(1, $fields);
        $this->assertSame('save', $fields[0]->name);
        $this->assertSame('1', $fields[0]->value);
        $this->assertSame('submit', $fields[0]->type);
    }

    public function testFormsReadTextarea(): void
    {
        $html = '<form method="post"><textarea name="note" required>Hello</textarea></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $field = $forms[0]->fields[0];
        $this->assertSame('note', $field->name);
        $this->assertSame('Hello', $field->value);
        $this->assertSame('textarea', $field->type);
        $this->assertTrue($field->isRequired);
    }

    public function testFormsCollectFileFields(): void
    {
        $html = '<form method="post"><input type="file" name="image" accept="image/*" required><input type="file" name="docs" multiple><input type="file" name="list[]" multiple></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $form = $forms[0];
        $this->assertSame([], $form->fields);
        $this->assertCount(3, $form->fileFields);
        $imageField = $form->fileFields[0];
        $this->assertSame('image', $imageField->name);
        $this->assertSame('file', $imageField->type);
        $this->assertSame(['image/*'], $imageField->options);
        $this->assertTrue($imageField->isRequired);
        $this->assertSame('docs[]', $form->fileFields[1]->name);
        $this->assertSame([''], $form->fileFields[1]->options);
        $this->assertSame('list[]', $form->fileFields[2]->name);
    }

    public function testFormsReadCheckboxes(): void
    {
        $html = '<form method="post"><input type="checkbox" name="agree" checked><input type="checkbox" name="news" value="yes"><input type="checkbox" name="tags[]" value="a" checked><input type="checkbox" name="tags[]" value="b" checked></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $fields = $forms[0]->fields;
        $this->assertCount(3, $fields);
        $this->assertSame('agree', $fields[0]->name);
        $this->assertSame('on', $fields[0]->value);
        $this->assertSame('checkbox', $fields[0]->type);
        $this->assertSame('a', $fields[1]->value);
        $this->assertSame('b', $fields[2]->value);
    }

    public function testFormsPickCheckedRadio(): void
    {
        $html = '<form method="post"><input type="radio" name="size" value="s" required><input type="radio" name="size" value="m"><input type="radio" name="size" value="l" checked></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $fields = $forms[0]->fields;
        $this->assertCount(1, $fields);
        $this->assertSame('size', $fields[0]->name);
        $this->assertSame('l', $fields[0]->value);
        $this->assertSame('radio', $fields[0]->type);
    }

    public function testFormsPickFirstRequiredRadio(): void
    {
        $html = '<form method="post"><input type="radio" name="size" value="s" required><input type="radio" name="size" value="m" required></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $this->assertSame(['size' => 's'], $this->fieldValues($forms[0]));
    }

    public function testFormsSkipOptionalRadio(): void
    {
        $html = '<form method="post"><input type="radio" name="size" value="s"><input type="radio" name="size" value="m"></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $this->assertSame([], $forms[0]->fields);
    }

    public function testFormsReadSelectedOption(): void
    {
        $html = '<form method="post"><select name="category" required><option value="">Choose</option><option value="1">One</option><option value="2" selected>Two</option></select></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $fields = $forms[0]->fields;
        $this->assertCount(1, $fields);
        $field = $fields[0];
        $this->assertSame('category', $field->name);
        $this->assertSame('2', $field->value);
        $this->assertSame('select', $field->type);
        $this->assertTrue($field->isRequired);
        $this->assertSame(['1', '2'], $field->options);
    }

    public function testFormsSelectDefaultsToFirst(): void
    {
        $html = '<form method="post"><select name="unit"><option>kg</option><option>g</option></select></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $field = $forms[0]->fields[0];
        $this->assertSame('kg', $field->value);
        $this->assertSame(['kg', 'g'], $field->options);
    }

    public function testFormsReadMultipleSelect(): void
    {
        $html = '<form method="post"><select name="tags[]" multiple><option value="a" selected>A</option><option value="b">B</option><option value="c" selected>C</option></select></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $fields = $forms[0]->fields;
        $this->assertCount(2, $fields);
        $this->assertSame('a', $fields[0]->value);
        $this->assertSame('c', $fields[1]->value);
    }

    public function testFormsEmptyMultipleSelect(): void
    {
        $html = '<form method="post"><select name="optional[]" multiple><option value="a">A</option></select><select name="required[]" multiple required><option value="b">B</option></select></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $fields = $forms[0]->fields;
        $this->assertCount(1, $fields);
        $this->assertSame('required[]', $fields[0]->name);
        $this->assertSame('', $fields[0]->value);
        $this->assertSame(['b'], $fields[0]->options);
    }

    public function testFormsReadSeveralForms(): void
    {
        $html = '<form method="post" action="/a"><input name="a"></form><form id="b" action="/b"><input name="b"></form>';

        $forms = PageAuditFormHelper::forms($html, self::PAGE_URL);

        $this->assertCount(2, $forms);
        $this->assertSame('/a', $forms[0]->action);
        $this->assertSame('/b', $forms[1]->action);
        $this->assertSame('GET', $forms[1]->method);
    }

    public function testFormsOfHtmlWithoutForms(): void
    {
        $forms = PageAuditFormHelper::forms('<p>No forms</p>', self::PAGE_URL);

        $this->assertSame([], $forms);
    }

    public function testEncodeJoinsFields(): void
    {
        $fields = [
            new PageAuditFormField(name: 'form[name]', value: 'a b', type: 'text', isRequired: true),
            new PageAuditFormField(name: 'q', value: 'x&y=z', type: 'text', isRequired: false)
        ];

        $body = PageAuditFormHelper::encode($fields);

        $this->assertSame('form%5Bname%5D=a%20b&q=x%26y%3Dz', $body);
    }

    public function testEncodeEmptyFields(): void
    {
        $body = PageAuditFormHelper::encode([]);

        $this->assertSame('', $body);
    }

    public function testDecodeSplitsBody(): void
    {
        $fields = PageAuditFormHelper::decode('form%5Bname%5D=a%20b&flag&empty=&q=x%3Dy');

        $this->assertCount(4, $fields);
        $this->assertSame('form[name]', $fields[0]->name);
        $this->assertSame('a b', $fields[0]->value);
        $this->assertSame('text', $fields[0]->type);
        $this->assertFalse($fields[0]->isRequired);
        $this->assertSame('flag', $fields[1]->name);
        $this->assertSame('', $fields[1]->value);
        $this->assertSame('', $fields[2]->value);
        $this->assertSame('x=y', $fields[3]->value);
    }

    public function testDecodeEmptyBody(): void
    {
        $fields = PageAuditFormHelper::decode('');

        $this->assertSame([], $fields);
    }

    public function testEncodeDecodeRoundTrip(): void
    {
        $fields = [
            new PageAuditFormField(name: 'items[0][name]', value: 'Milk & bread', type: 'text', isRequired: false),
            new PageAuditFormField(name: '_token', value: 'abc+/=', type: 'text', isRequired: false)
        ];

        $body = PageAuditFormHelper::encode($fields);
        $decoded = PageAuditFormHelper::decode($body);

        $this->assertEquals($fields, $decoded);
    }

    #[DataProvider('provideLastNameSegmentCases')]
    public function testLastNameSegment(string $name, string $expected): void
    {
        $segment = PageAuditFormHelper::lastNameSegment($name);

        $this->assertSame($expected, $segment);
    }

    public static function provideLastNameSegmentCases(): Generator
    {
        yield 'plain' => ['email', 'email'];
        yield 'nested' => ['user[profile][email]', 'email'];
        yield 'numeric index' => ['items[0][price]', 'price'];
        yield 'list suffix' => ['tags[]', 'tags'];
        yield 'trailing index' => ['items[0]', 'items'];
        yield 'underscore' => ['_token', '_token'];
        yield 'digits only' => ['123', '123'];
        yield 'empty' => ['', ''];
    }

    /**
     * @return array<string, string>
     */
    private function fieldValues(PageAuditForm $form): array
    {
        $values = [];
        foreach ($form->fields as $field) {
            $name = $field->name;
            $values[$name] = $field->value;
        }

        return $values;
    }
}
