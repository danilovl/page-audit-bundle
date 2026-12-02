<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditForm,
    PageAuditFormField,
    PageAuditQueueItem,
    PageAuditRequestInputs,
    PageAuditResponse,
    PageAuditRun,
    PageAuditScenario,
    PageAuditServerMetrics,
    PageAuditSettings,
    PageAuditValues
};
use Danilovl\PageAuditBundle\Helper\{
    PageAuditArrayHelper,
    PageAuditFormHelper,
    PageAuditHtmlHelper
};
use DateTimeImmutable;

readonly class PageAuditFormFiller
{
    private const string ERROR_SEPARATOR = ': ';

    private const array DATE_FORMATS = [
        'date' => 'Y-m-d',
        'month' => 'Y-m',
        'datetime-local' => 'Y-m-d\TH:i'
    ];

    private const array FIXABLE_STATUSES = [200, 302, 303, 400, 422];

    public function __construct(
        private PageAuditParameterResolver $pageAuditParameterResolver,
        private PageAuditPlaceholderResolver $pageAuditPlaceholderResolver,
        private PageAuditFixtureService $pageAuditFixtureService,
        private PageAuditScenarioRegistry $pageAuditScenarioRegistry,
        private PageAuditValueGuesser $pageAuditValueGuesser,
        private PageAuditRequestInputScanner $pageAuditRequestInputScanner
    ) {}

    public function files(PageAuditForm $form, ?PageAuditScenario $scenario): PageAuditValues
    {
        $files = new PageAuditValues;
        foreach ($form->fileFields as $field) {
            $fieldName = $field->name;
            $scenarioPath = $scenario->files[$fieldName] ?? null;
            $path = $this->pageAuditFixtureService->path($field, $scenarioPath);
            $files = $files->with($fieldName, $path);
        }

        return $files;
    }

    public function fill(
        PageAuditRun $run,
        PageAuditForm $form,
        ?PageAuditScenario $scenario
    ): ?string {
        $fields = [];
        $usedByOptions = [];
        foreach ($form->fields as $field) {
            $value = $this->initialValue($run, $field);
            $optionsKey = implode('|', $field->options);
            $isDuplicate = $field->type === 'select' && $field->options !== [] && in_array($value, $usedByOptions[$optionsKey] ?? [], true);
            if ($isDuplicate) {
                $value = $this->nextOption($field->options, $value, 1);
            }

            if ($field->type === 'select') {
                $usedByOptions[$optionsKey][] = $value;
            }

            $fields[] = $this->withValue($field, $value);
        }

        return $this->applyScenario($run, $fields, $scenario);
    }

    public function isRejected(
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics
    ): bool {
        if ($item->isRead()) {
            return false;
        }

        $hasFormErrors = $metrics !== null && $metrics->formErrors !== [];
        $isRejectedStatus = in_array($response->statusCode, [400, 422], true);

        return $hasFormErrors || $isRejectedStatus;
    }

    public function fix(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        ?PageAuditServerMetrics $metrics,
        PageAuditSettings $settings,
        ?string $formHtml
    ): ?PageAuditQueueItem {
        $nextAttempt = $item->fixAttempt + 1;
        $isFixable = in_array($response->statusCode, self::FIXABLE_STATUSES, true);

        if ($nextAttempt > $settings->simulation->fixAttempts || !$isFixable) {
            return null;
        }

        $scenario = $this->pageAuditScenarioRegistry->get($item->route, $run);
        $body = $item->isJson()
            ? $this->fixJson($run, $item, $response, $nextAttempt)
            : $this->fixForm($run, $item, $formHtml, $metrics, $scenario, $nextAttempt);

        return $body === null || $body === $item->body ? null : $item->withBody($body, $nextAttempt);
    }

    /**
     * @return list<string>
     */
    public function missingChoices(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        ?PageAuditServerMetrics $metrics,
        ?string $formHtml
    ): array {
        $errorNames = $this->errorNames($metrics->formErrors ?? []);
        $form = $formHtml === null ? null : $this->htmlForm($run, $item, $formHtml);

        if ($errorNames === [] || $form === null) {
            return [];
        }

        $missing = [];
        $allFields = [...$form->fields, ...$form->fileFields];
        foreach ($errorNames as $errorName) {
            $isMissing = true;
            foreach ($allFields as $field) {
                $errorPrefix = $errorName . '[';
                $isMatched = $field->name === $errorName || str_starts_with($field->name, $errorPrefix);
                $isEmptyChoice = $field->type === 'select' && $field->options === [];

                if ($isMatched && !$isEmptyChoice) {
                    $isMissing = false;
                }
            }

            if ($isMissing) {
                $missing[] = $errorName;
            }
        }

        return $missing;
    }

    private function fixForm(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        ?string $formHtml,
        ?PageAuditServerMetrics $metrics,
        ?PageAuditScenario $scenario,
        int $attempt
    ): ?string {
        $errorNames = $this->errorNames($metrics->formErrors ?? []);
        if ($errorNames === []) {
            return null;
        }

        $htmlFields = $formHtml === null ? null : $this->htmlFields($run, $item, $formHtml);
        $fields = $htmlFields ?? PageAuditFormHelper::decode($item->body ?? '');
        $fixed = [];
        $isChanged = false;
        foreach ($fields as $field) {
            $isError = $this->isErrorField($field->name, $errorNames);
            if (!$isError) {
                $value = $this->initialValue($run, $field);
                $fixed[] = $this->withValue($field, $value);

                continue;
            }

            $value = $this->fixValue($run, $field, $attempt);
            $isChanged = $isChanged || $value !== $field->value;
            $fixed[] = $this->withValue($field, $value);
        }

        if (!$isChanged) {
            return null;
        }

        return $this->applyScenario($run, $fixed, $scenario);
    }

    private function fixJson(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        PageAuditResponse $response,
        int $attempt
    ): ?string {
        $errors = json_decode($response->body, true);
        $payload = json_decode($item->body ?? '{}', true);
        $errorFields = is_array($errors) ? $this->jsonErrorFields($errors) : [];

        if ($errorFields === [] || !is_array($payload)) {
            return null;
        }

        $inputs = $this->pageAuditRequestInputScanner->scan($item->route);
        foreach ($errorFields as $errorField) {
            $field = (string) $errorField;
            $current = $payload[$field] ?? null;
            $isRequired = $inputs->body->has($field) && !$inputs->isNullable($field);
            $currentText = is_scalar($current) ? (string) $current : '';
            $alternative = $this->pageAuditValueGuesser->nextDateValue($field, $currentText)
                ?? $this->pageAuditValueGuesser->guess($run, $field, $inputs->body->candidates($field), null, $attempt);
            $isAlternative = $alternative !== null && $alternative !== $currentText;
            if ($isAlternative) {
                $type = $inputs->type($field);
                $isInt = $type === PageAuditRequestInputs::TYPE_INT || is_int($current);
                $payload[$field] = $isInt && is_numeric($alternative) ? (int) $alternative : $alternative;

                continue;
            }

            if (!$isRequired) {
                $payload = $this->clearJsonField($payload, $field, $attempt);
            }
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? null : $json;
    }

    /**
     * @param array<mixed> $errors
     * @return list<string>
     */
    private function jsonErrorFields(array $errors): array
    {
        $fields = [];
        $errorMap = PageAuditArrayHelper::array($errors, 'errors');
        foreach ($errorMap as $field => $message) {
            $fields[] = (string) $field;
        }

        $violations = PageAuditArrayHelper::rows($errors, 'violations');
        foreach ($violations as $violation) {
            $propertyPath = PageAuditArrayHelper::string($violation, 'propertyPath');
            $segments = preg_split('~[.\[\]]+~', $propertyPath, -1, PREG_SPLIT_NO_EMPTY);
            $lastSegment = $segments === false || $segments === [] ? '' : end($segments);
            if ($lastSegment !== '') {
                $fields[] = $lastSegment;
            }
        }

        return $fields;
    }

    /**
     * @param array<mixed> $payload
     * @return array<mixed>
     */
    private function clearJsonField(
        array $payload,
        string $field,
        int $attempt
    ): array {
        foreach ($payload as $key => $value) {
            if ($key === $field) {
                $payload[$key] = $attempt === 1 ? null : [];

                continue;
            }

            if (is_array($value)) {
                $payload[$key] = $this->clearJsonField($value, $field, $attempt);
            }
        }

        if ($attempt > 2) {
            unset($payload[$field]);
        }

        return $payload;
    }

    /**
     * @return list<PageAuditFormField>|null
     */
    private function htmlFields(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        string $html
    ): ?array {
        $form = $this->htmlForm($run, $item, $html);

        return $form?->fields;
    }

    private function htmlForm(
        PageAuditRun $run,
        PageAuditQueueItem $item,
        string $html
    ): ?PageAuditForm {
        $baseHost = parse_url($run->baseUrl, PHP_URL_HOST);
        $forms = PageAuditFormHelper::forms($html, $item->referer ?? $item->url);
        foreach ($forms as $form) {
            $actionUrl = PageAuditHtmlHelper::localUrl($form->action, $baseHost);

            if ($actionUrl === $item->url) {
                return $form;
            }
        }

        return null;
    }

    /**
     * @param list<string> $formErrors
     * @return list<string>
     */
    private function errorNames(array $formErrors): array
    {
        $names = [];
        foreach ($formErrors as $formError) {
            $path = explode(self::ERROR_SEPARATOR, $formError, 2)[0];
            $segments = explode('.', $path);
            if (count($segments) < 2) {
                continue;
            }

            $root = array_shift($segments);
            $names[] = $root . '[' . implode('][', $segments) . ']';
        }

        return $names;
    }

    /**
     * @param list<string> $errorNames
     */
    private function isErrorField(string $name, array $errorNames): bool
    {
        foreach ($errorNames as $errorName) {
            $errorPrefix = $errorName . '[';
            $isPrefix = $name === $errorName || str_starts_with($name, $errorPrefix);
            if ($isPrefix) {
                return true;
            }
        }

        return false;
    }

    private function initialValue(PageAuditRun $run, PageAuditFormField $field): string
    {
        if ($field->type === 'password') {
            return $run->password;
        }

        $isZeroAmount = $this->pageAuditValueGuesser->isZeroAmount($field);
        if ($isZeroAmount) {
            return $this->pageAuditValueGuesser->amountValue($field->name);
        }

        $isEmptyRequired = $field->value === '' && $field->isRequired;

        return $isEmptyRequired ? $this->generatedValue($run, $field, 0) : $field->value;
    }

    private function fixValue(
        PageAuditRun $run,
        PageAuditFormField $field,
        int $attempt
    ): string {
        if ($field->type === 'password') {
            return $run->password;
        }

        if ($field->type === 'select') {
            return $field->options === [] ? $this->generatedValue($run, $field, $attempt) : $this->nextOption($field->options, $field->value, $attempt);
        }

        $namedDate = $this->pageAuditValueGuesser->nextDateValue($field->name, $field->value);
        $fieldType = $field->type;
        $isTextField = !isset(self::DATE_FORMATS[$fieldType]);

        if ($namedDate !== null && $isTextField) {
            return $namedDate;
        }

        $dateFormat = self::DATE_FORMATS[$fieldType] ?? null;
        if ($dateFormat !== null) {
            $modifier = sprintf('+%d month', $attempt);
            $date = new DateTimeImmutable;

            return $date->modify($modifier)->format($dateFormat);
        }

        if ($field->value === '') {
            return $this->generatedValue($run, $field, $attempt);
        }

        $isNumber = is_numeric($field->value);
        if ($isNumber) {
            return $this->pageAuditValueGuesser->amountValue($field->name);
        }

        return $field->value . ' ' . ($attempt + 1);
    }

    private function generatedValue(
        PageAuditRun $run,
        PageAuditFormField $field,
        int $attempt
    ): string {
        $isAutocomplete = $field->type === 'select' && $field->options === [];
        if ($isAutocomplete) {
            $segment = PageAuditFormHelper::lastNameSegment($field->name);
            $id = $this->pageAuditParameterResolver->idForName($run, $segment, $attempt);
            if ($id !== null) {
                return $id;
            }
        }

        return $this->pageAuditValueGuesser->formValue($field);
    }

    /**
     * @param list<string> $options
     */
    private function nextOption(
        array $options,
        string $current,
        int $step
    ): string {
        $count = count($options);
        if ($count === 0) {
            return $current;
        }

        $currentIndex = array_search($current, $options, true);
        $index = $currentIndex === false ? 0 : $currentIndex + $step;
        $index %= $count;

        return $options[$index];
    }

    /**
     * @param list<PageAuditFormField> $fields
     */
    private function applyScenario(
        PageAuditRun $run,
        array $fields,
        ?PageAuditScenario $scenario
    ): ?string {
        if ($scenario === null || $scenario->form === []) {
            return PageAuditFormHelper::encode($fields);
        }

        $values = $this->pageAuditPlaceholderResolver->resolveMap($run, $scenario->form);
        if ($values === null) {
            return null;
        }

        $result = [];
        foreach ($fields as $field) {
            $isOverridden = $values->has($field->name);
            if (!$isOverridden) {
                $result[] = $field;
            }
        }

        foreach ($values->values as $name => $value) {
            $result[] = new PageAuditFormField(name: $name, value: $value, type: 'text', isRequired: false);
        }

        return PageAuditFormHelper::encode($result);
    }

    private function withValue(PageAuditFormField $field, string $value): PageAuditFormField
    {
        return new PageAuditFormField(
            name: $field->name,
            value: $value,
            type: $field->type,
            isRequired: $field->isRequired,
            options: $field->options
        );
    }
}
