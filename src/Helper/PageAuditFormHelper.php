<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditForm,
    PageAuditFormField
};
use Dom\{
    Element,
    HTMLDocument
};
use Throwable;

class PageAuditFormHelper
{
    private const string METHOD_POST = 'POST';

    private const array BUTTON_TYPES = ['submit', 'button', 'image', 'reset'];

    private const array CHECKABLE_TYPES = ['checkbox', 'radio'];

    /**
     * @return list<PageAuditForm>
     */
    public static function forms(string $html, string $pageUrl): array
    {
        try {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (Throwable) {
            return [];
        }

        $forms = [];
        $formElements = $document->querySelectorAll('form');
        foreach ($formElements as $formElement) {
            $method = $formElement->getAttribute('method') ?? 'get';
            $method = mb_strtoupper($method);
            $hasId = $formElement->hasAttribute('id');

            if ($method !== self::METHOD_POST && !$hasId) {
                continue;
            }

            $action = $formElement->getAttribute('action') ?? '';
            $action = $action === '' ? $pageUrl : html_entity_decode($action, ENT_QUOTES | ENT_HTML5);
            $forms[] = self::createForm($formElement, $method, $action);
        }

        return $forms;
    }

    /**
     * @param list<PageAuditFormField> $fields
     */
    public static function encode(array $fields): string
    {
        $pairs = [];
        foreach ($fields as $field) {
            $pairs[] = rawurlencode($field->name) . '=' . rawurlencode($field->value);
        }

        return implode('&', $pairs);
    }

    /**
     * @return list<PageAuditFormField>
     */
    public static function decode(string $body): array
    {
        $fields = [];
        $pairs = $body === '' ? [] : explode('&', $body);
        foreach ($pairs as $pair) {
            $parts = explode('=', $pair, 2);
            $name = rawurldecode($parts[0]);
            $value = rawurldecode($parts[1] ?? '');
            $fields[] = new PageAuditFormField(name: $name, value: $value, type: 'text', isRequired: false);
        }

        return $fields;
    }

    public static function lastNameSegment(string $name): string
    {
        preg_match_all('~[A-Za-z_][A-Za-z0-9_]*~', $name, $matches);
        $segments = $matches[0];
        $lastSegment = end($segments);

        return $lastSegment === false ? $name : $lastSegment;
    }

    private static function createForm(
        Element $formElement,
        string $method,
        string $action
    ): PageAuditForm {
        $fields = [];
        $fileFields = [];
        $hasSubmit = false;
        $checkedRadios = [];
        $elements = $formElement->querySelectorAll('input, select, textarea, button');
        foreach ($elements as $element) {
            $name = $element->getAttribute('name');
            $isDisabled = $element->hasAttribute('disabled');

            if ($name === null || $name === '' || $isDisabled) {
                continue;
            }

            $tagName = mb_strtolower($element->tagName);
            $type = mb_strtolower($element->getAttribute('type') ?? ($tagName === 'button' ? 'submit' : 'text'));
            $isRequired = $element->hasAttribute('required');
            $value = $element->getAttribute('value') ?? '';

            if ($tagName === 'select') {
                $fields = [...$fields, ...self::selectFields($element, $name, $isRequired)];

                continue;
            }

            if ($tagName === 'textarea') {
                $fields[] = new PageAuditFormField(name: $name, value: $element->textContent ?? '', type: 'textarea', isRequired: $isRequired);

                continue;
            }

            if ($type === 'file') {
                $accept = $element->getAttribute('accept') ?? '';
                $isMultiple = $element->hasAttribute('multiple');
                $isListName = str_ends_with($name, '[]');
                $fileName = $isMultiple && !$isListName ? $name . '[]' : $name;
                $fileFields[] = new PageAuditFormField(name: $fileName, value: '', type: 'file', isRequired: $isRequired, options: [$accept]);

                continue;
            }

            $isButton = in_array($type, self::BUTTON_TYPES, true);
            if ($isButton) {
                if (!$hasSubmit && $type === 'submit') {
                    $fields[] = new PageAuditFormField(name: $name, value: $value, type: $type, isRequired: false);
                    $hasSubmit = true;
                }

                continue;
            }

            $isCheckable = in_array($type, self::CHECKABLE_TYPES, true);
            if ($isCheckable) {
                $isChecked = $element->hasAttribute('checked');
                $isRadioPending = $type === 'radio' && $isRequired && !isset($checkedRadios[$name]);

                if ($isChecked || $isRadioPending) {
                    $checkedValue = $value === '' ? 'on' : $value;
                    $fields = self::replaceRadio($fields, $name, $type, $isChecked);
                    $fields[] = new PageAuditFormField(name: $name, value: $checkedValue, type: $type, isRequired: $isRequired);
                    $checkedRadios[$name] = $isChecked || ($checkedRadios[$name] ?? false);
                }

                continue;
            }

            $fields[] = new PageAuditFormField(name: $name, value: $value, type: $type, isRequired: $isRequired);
        }

        $id = $formElement->getAttribute('id');

        return new PageAuditForm(method: $method, action: $action, fields: $fields, fileFields: $fileFields, id: $id);
    }

    /**
     * @param list<PageAuditFormField> $fields
     * @return list<PageAuditFormField>
     */
    private static function replaceRadio(
        array $fields,
        string $name,
        string $type,
        bool $isChecked
    ): array {
        if ($type !== 'radio' || !$isChecked) {
            return $fields;
        }

        $kept = array_filter($fields, static fn (PageAuditFormField $field): bool => $field->name !== $name);

        return array_values($kept);
    }

    /**
     * @return list<PageAuditFormField>
     */
    private static function selectFields(
        Element $element,
        string $name,
        bool $isRequired
    ): array {
        $isMultiple = $element->hasAttribute('multiple');
        $options = [];
        $selected = [];
        $firstValue = null;
        $optionElements = $element->querySelectorAll('option');
        foreach ($optionElements as $optionElement) {
            $optionValue = $optionElement->getAttribute('value') ?? ($optionElement->textContent ?? '');
            $firstValue ??= $optionValue;

            if ($optionValue !== '') {
                $options[] = $optionValue;
            }

            $isSelected = $optionElement->hasAttribute('selected');
            if ($isSelected) {
                $selected[] = $optionValue;
            }
        }

        if ($selected === [] && !$isMultiple && $firstValue !== null) {
            $selected[] = $firstValue;
        }

        if ($selected === [] && !$isRequired) {
            return [];
        }

        if ($selected === []) {
            $selected[] = '';
        }

        $fields = [];
        foreach ($selected as $value) {
            $fields[] = new PageAuditFormField(name: $name, value: $value, type: 'select', isRequired: $isRequired, options: $options);
        }

        return $fields;
    }
}
