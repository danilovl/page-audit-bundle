<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditFormField,
    PageAuditOpenApiParameter,
    PageAuditRun,
    PageAuditSettings
};
use Danilovl\PageAuditBundle\Helper\PageAuditFormHelper;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

readonly class PageAuditValueGuesser
{
    private const string ID_SUFFIX_PATTERN = '~(_id|Id)$~';

    private const string ZERO_PATTERN = '~^0+([.,]0+)?$~';

    private const string UNIQUE_PLACEHOLDER = '{unique}';

    private const array NUMBER_TYPES = ['integer', 'number', 'int', 'float', 'bool'];

    public function __construct(
        private PageAuditSettings $settings,
        private PageAuditParameterResolver $pageAuditParameterResolver,
        #[Autowire('%kernel.default_locale%')]
        private string $defaultLocale
    ) {}

    /**
     * @param list<string> $candidates
     */
    public function guess(
        PageAuditRun $run,
        string $name,
        array $candidates = [],
        ?PageAuditOpenApiParameter $openApiParameter = null,
        int $attempt = 0
    ): ?string {
        $segment = PageAuditFormHelper::lastNameSegment($name);
        $passwordValue = $this->passwordValue($run, $segment);
        if ($passwordValue !== null) {
            return $passwordValue;
        }

        $baseName = preg_replace(self::ID_SUFFIX_PATTERN, '', $segment) ?? $segment;
        $learned = $run->learnedValues[$name] ?? $run->learnedValues[$segment] ?? $run->learnedValues[$baseName] ?? null;
        $isLearnedCandidate = $learned !== null && ($candidates === [] || in_array($learned, $candidates, true));

        if ($isLearnedCandidate && $attempt === 0) {
            return $learned;
        }

        if ($candidates !== []) {
            $index = $attempt % count($candidates);

            return $candidates[$index];
        }

        $openApiValue = $openApiParameter?->value();

        if ($openApiValue !== null && $attempt === 0) {
            return $openApiValue;
        }

        $nameValue = $this->nameValue($segment, $attempt);
        if ($nameValue !== null) {
            return $nameValue;
        }

        $id = $this->pageAuditParameterResolver->idForName($run, $segment, $attempt);
        $isBaseDifferent = $baseName !== $segment;

        if ($id === null && $isBaseDifferent) {
            $id = $this->pageAuditParameterResolver->idForName($run, $baseName, $attempt);
        }

        return $id ?? $learned ?? $openApiValue;
    }

    public function fallback(string $name, string $type = ''): string
    {
        $segment = PageAuditFormHelper::lastNameSegment($name);
        $nameValue = $this->nameValue($segment);
        if ($nameValue !== null) {
            return $nameValue;
        }

        $isNumber = in_array($type, self::NUMBER_TYPES, true);

        return $isNumber ? '1' : $this->defaultText();
    }

    public function defaultText(): string
    {
        return $this->settings->heuristics->values->defaultText;
    }

    public function formValue(PageAuditFormField $field): string
    {
        if ($field->options !== []) {
            return $field->options[0];
        }

        $today = new DateTimeImmutable;
        $segment = PageAuditFormHelper::lastNameSegment($field->name);
        $nameValue = $this->nameValue($segment);
        $isAmount = $this->isAmountName($segment);
        $textValue = $nameValue ?? ($isAmount ? $this->amountValue($segment) : $this->defaultText());
        $numberValue = $nameValue ?? $this->amountValue($segment);

        return match ($field->type) {
            'email' => 'page-audit@example.com',
            'number', 'range' => $numberValue,
            'date' => $today->format('Y-m-d'),
            'datetime-local' => $today->format('Y-m-d\TH:i'),
            'month' => $today->format('Y-m'),
            'week' => $today->format('Y-\WW'),
            'time' => '12:00',
            'url' => 'https://example.com',
            'tel' => '123456789',
            'color' => '#336699',
            'password' => 'PageAudit-123',
            default => $textValue
        };
    }

    public function isZeroAmount(PageAuditFormField $field): bool
    {
        $isZero = preg_match(self::ZERO_PATTERN, $field->value) === 1;
        $segment = PageAuditFormHelper::lastNameSegment($field->name);
        $isAmount = $this->isAmountName($segment);

        return $isZero && $isAmount;
    }

    public function amountValue(string $name): string
    {
        $values = $this->settings->heuristics->values;
        $isRate = preg_match($values->ratePattern, $name) === 1;

        return $isRate ? $values->rateValue : $values->amountValue;
    }

    public function passwordValue(PageAuditRun $run, string $name): ?string
    {
        if ($run->password === '') {
            return null;
        }

        $values = $this->settings->heuristics->values;
        $isNew = preg_match($values->newPasswordPattern, $name) === 1;
        if ($isNew) {
            return $run->password . $values->newPasswordSuffix;
        }

        $isCurrent = preg_match($values->currentPasswordPattern, $name) === 1;

        return $isCurrent ? $run->password : null;
    }

    public function nextDateValue(string $name, string $current): ?string
    {
        $firstValue = $this->dateValue($name, 0);
        if ($firstValue === null) {
            return null;
        }

        $values = [];
        $formatCount = count($this->settings->heuristics->values->dateFormats);
        for ($index = 0; $index < $formatCount; $index++) {
            $value = $this->dateValue($name, $index);
            $isNew = $value !== null && !in_array($value, $values, true);
            if ($isNew) {
                $values[] = $value;
            }
        }

        $position = array_search($current, $values, true);
        if ($position === false) {
            return $values[0] ?? null;
        }

        $nextPosition = $position + 1;

        return $values[$nextPosition] ?? null;
    }

    public function dateValue(string $name, int $attempt): ?string
    {
        $values = $this->settings->heuristics->values;
        $formatCount = count($values->dateFormats);
        $segment = PageAuditFormHelper::lastNameSegment($name);
        foreach ($values->dates as $pattern => $modifier) {
            $isMatched = preg_match($pattern, $segment) === 1;

            if (!$isMatched || $formatCount === 0) {
                continue;
            }

            $formatIndex = $attempt % $formatCount;
            $format = $values->dateFormats[$formatIndex];
            $today = new DateTimeImmutable;

            return $today->modify($modifier)->format($format);
        }

        return null;
    }

    private function isAmountName(string $name): bool
    {
        return preg_match($this->settings->heuristics->values->amountPattern, $name) === 1;
    }

    private function nameValue(string $name, int $attempt = 0): ?string
    {
        $values = $this->settings->heuristics->values;
        $dateValue = $this->dateValue($name, $attempt);
        if ($dateValue !== null) {
            return $dateValue;
        }

        $today = new DateTimeImmutable;
        foreach ($values->formats as $pattern => $format) {
            $isMatched = preg_match($pattern, $name) === 1;
            if ($isMatched) {
                return $today->format($format);
            }
        }

        foreach ($values->texts as $pattern => $value) {
            $isMatched = preg_match($pattern, $name) === 1;
            if ($isMatched) {
                $unique = bin2hex(random_bytes(3));

                return str_replace(self::UNIQUE_PLACEHOLDER, $unique, $value);
            }
        }

        foreach ($values->numbers as $pattern => $value) {
            $isMatched = preg_match($pattern, $name) === 1;
            if ($isMatched) {
                return $value;
            }
        }

        $isLocale = preg_match($values->localePattern, $name) === 1;
        if ($isLocale) {
            return $this->defaultLocale;
        }

        $isSearch = preg_match($values->searchPattern, $name) === 1;

        return $isSearch ? $values->searchValue : null;
    }
}
