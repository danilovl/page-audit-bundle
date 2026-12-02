<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Encoder;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Throwable;
use Twig\Environment;
use Twig\{
    TwigFilter,
    TwigFunction
};

class PageAuditTwigEncoder implements PageAuditParameterEncoderInterface
{
    /**
     * @var list<callable>|null
     */
    private ?array $callables = null;

    public function __construct(
        private readonly PageAuditSettings $settings,
        private readonly ?Environment $twig = null
    ) {}

    public function encode(string $value): ?string
    {
        $isNumber = ctype_digit($value);
        if (!$isNumber) {
            return null;
        }

        $callables = $this->callables();
        foreach ($callables as $callable) {
            try {
                $encoded = $callable((int) $value);
            } catch (Throwable) {
                continue;
            }

            $isEncoded = is_string($encoded) && $encoded !== '' && $encoded !== $value;
            if ($isEncoded) {
                return $encoded;
            }
        }

        return null;
    }

    /**
     * @return list<callable>
     */
    private function callables(): array
    {
        if ($this->callables !== null) {
            return $this->callables;
        }

        $this->callables = [];

        if ($this->twig === null) {
            return $this->callables;
        }

        $extensions = $this->twig->getExtensions();
        foreach ($extensions as $extension) {
            $items = [...$extension->getFilters(), ...$extension->getFunctions()];
            foreach ($items as $item) {
                $callable = $this->resolveCallable($item);
                if ($callable !== null) {
                    $this->callables[] = $callable;
                }
            }
        }

        return $this->callables;
    }

    private function resolveCallable(TwigFilter|TwigFunction $item): ?callable
    {
        $isEncoder = preg_match($this->settings->heuristics->twigEncoderPattern, $item->getName()) === 1;
        $isEnvironmentNeeded = $item->needsEnvironment() || $item->needsContext() || $item->needsCharset();

        if (!$isEncoder || $isEnvironmentNeeded) {
            return null;
        }

        $callable = $item->getCallable();
        $isRuntime = is_array($callable) && is_string($callable[0]) && !is_callable($callable);
        if ($isRuntime && $this->twig !== null) {
            try {
                $runtime = $this->twig->getRuntime($callable[0]);
            } catch (Throwable) {
                return null;
            }

            $method = $callable[1];
            $runtimeCallable = [$runtime, $method];

            return is_callable($runtimeCallable) ? $runtimeCallable : null;
        }

        return is_callable($callable) ? $callable : null;
    }
}
