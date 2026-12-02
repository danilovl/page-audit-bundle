<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditRun,
    PageAuditValues
};
use DateTimeImmutable;
use Throwable;

readonly class PageAuditPlaceholderResolver
{
    private const string PLACEHOLDER_PATTERN = '~^\{(sql|date|datetime|month|password|user_id)(?::(.*))?\}$~s';

    public function __construct(private PageAuditSandboxService $pageAuditSandboxService) {}

    public function isPlaceholder(string $value): bool
    {
        return preg_match(self::PLACEHOLDER_PATTERN, $value) === 1;
    }

    public function resolve(PageAuditRun $run, string $value): ?string
    {
        $isMatched = preg_match(self::PLACEHOLDER_PATTERN, $value, $matches) === 1;
        if (!$isMatched) {
            return $value;
        }

        $type = $matches[1];
        $argument = $matches[2] ?? '';

        return match ($type) {
            'sql' => $this->sql($run, $argument),
            'date' => $this->date($argument, 'Y-m-d'),
            'datetime' => $this->date($argument, 'Y-m-d\TH:i'),
            'month' => $this->date($argument, 'Y-m'),
            'user_id' => $run->userId,
            default => $run->password
        };
    }

    /**
     * @param array<string, string> $values
     */
    public function resolveMap(PageAuditRun $run, array $values): ?PageAuditValues
    {
        $resolved = new PageAuditValues;
        foreach ($values as $name => $value) {
            $resolvedValue = $this->resolve($run, $value);
            if ($resolvedValue === null) {
                return null;
            }

            $resolved = $resolved->with($name, $resolvedValue);
        }

        return $resolved;
    }

    public function resolveJson(PageAuditRun $run, mixed $value): mixed
    {
        if (is_array($value)) {
            $resolved = [];
            foreach ($value as $key => $item) {
                $resolved[$key] = $this->resolveJson($run, $item);
            }

            return $resolved;
        }

        $isPlaceholder = is_string($value) && $this->isPlaceholder($value);
        if (!$isPlaceholder) {
            return $value;
        }

        $resolved = $this->resolve($run, $value);
        $isInteger = $resolved !== null && preg_match('~^-?\d+$~', $resolved) === 1;

        return $isInteger ? (int) $resolved : $resolved;
    }

    private function sql(PageAuditRun $run, string $sql): ?string
    {
        $sql = str_replace('{user_id}', (string) $run->userId, $sql);

        try {
            $connection = $this->pageAuditSandboxService->getConnection($run);
            $value = $connection->fetchOne($sql);
        } catch (Throwable) {
            return null;
        }

        $isValue = is_scalar($value) && $value !== false;

        return $isValue ? (string) $value : null;
    }

    private function date(string $modifier, string $format): string
    {
        $date = new DateTimeImmutable;

        if ($modifier !== '') {
            $date = $date->modify($modifier);
        }

        return $date->format($format);
    }
}
