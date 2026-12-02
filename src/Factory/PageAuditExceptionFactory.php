<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Factory;

use Danilovl\PageAuditBundle\DTO\PageAuditException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

readonly class PageAuditExceptionFactory
{
    private const int TRACE_LIMIT = 25;

    private const int MESSAGE_LIMIT = 2_000;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir
    ) {}

    public function create(Throwable $throwable): PageAuditException
    {
        $trace = [];
        $frames = array_slice($throwable->getTrace(), 0, self::TRACE_LIMIT);
        foreach ($frames as $frame) {
            $file = isset($frame['file']) ? $this->relativePath($frame['file']) : '[internal]';
            $line = $frame['line'] ?? 0;
            $class = $frame['class'] ?? '';
            $type = $frame['type'] ?? '';
            $trace[] = $file . ':' . $line . '  ' . $class . $type . $frame['function'] . '()';
        }

        $previous = $throwable->getPrevious();
        $previousMessage = $previous === null ? null : $previous::class . ': ' . $previous->getMessage();

        return new PageAuditException(
            class: $throwable::class,
            message: mb_substr($throwable->getMessage(), 0, self::MESSAGE_LIMIT),
            file: $this->relativePath($throwable->getFile()),
            line: $throwable->getLine(),
            trace: $trace,
            previous: $previousMessage === null ? null : mb_substr($previousMessage, 0, self::MESSAGE_LIMIT)
        );
    }

    private function relativePath(string $path): string
    {
        $prefix = $this->projectDir . '/';

        return str_starts_with($path, $prefix) ? mb_substr($path, mb_strlen($prefix)) : $path;
    }
}
