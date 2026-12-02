<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use Symfony\Component\Routing\RouterInterface;
use Throwable;

class PageAuditControllerReflector
{
    private const string INVOKE = '__invoke';

    /**
     * @var array<string, ReflectionMethod|false>
     */
    private array $methods = [];

    /**
     * @var array<string, string>
     */
    private array $sources = [];

    public function __construct(private readonly RouterInterface $router) {}

    public function method(string $routeName): ?ReflectionMethod
    {
        if (array_key_exists($routeName, $this->methods)) {
            $cached = $this->methods[$routeName];

            return $cached === false ? null : $cached;
        }

        $method = $this->resolveMethod($routeName);
        $this->methods[$routeName] = $method ?? false;

        return $method;
    }

    /**
     * @return list<ReflectionParameter>
     */
    public function parameters(string $routeName): array
    {
        $method = $this->method($routeName);

        return $method === null ? [] : $method->getParameters();
    }

    public function source(string $routeName): string
    {
        if (isset($this->sources[$routeName])) {
            return $this->sources[$routeName];
        }

        $method = $this->method($routeName);
        if ($method === null) {
            $this->sources[$routeName] = '';

            return '';
        }

        $methodSource = $this->methodSource($method);
        $parts = [$methodSource];
        $dependencyClasses = $this->usedDependencyClasses($method, $methodSource);
        foreach ($dependencyClasses as $dependencyClass) {
            $parts[] = $this->classSource($dependencyClass);
        }

        $this->sources[$routeName] = implode("\n", $parts);

        return $this->sources[$routeName];
    }

    private function resolveMethod(string $routeName): ?ReflectionMethod
    {
        $route = $this->router->getRouteCollection()->get($routeName);
        $controller = $route?->getDefault('_controller');
        if (!is_string($controller)) {
            return null;
        }

        $parts = preg_split('~::|:(?!:)~', $controller, 2);
        if ($parts === false) {
            return null;
        }

        $class = $parts[0];
        $methodName = $parts[1] ?? self::INVOKE;
        $isMethodExists = class_exists($class) && method_exists($class, $methodName);
        if (!$isMethodExists) {
            return null;
        }

        try {
            return new ReflectionMethod($class, $methodName);
        } catch (Throwable) {
            return null;
        }
    }

    private function methodSource(ReflectionMethod $method): string
    {
        $fileName = $method->getFileName();
        $startLine = $method->getStartLine();
        $endLine = $method->getEndLine();

        if ($fileName === false || $startLine === false || $endLine === false) {
            return '';
        }

        $lines = file($fileName);
        if ($lines === false) {
            return '';
        }

        $length = $endLine - $startLine + 1;
        $methodLines = array_slice($lines, $startLine - 1, $length);
        $classStartLine = $method->getDeclaringClass()->getStartLine();
        $headerLength = $classStartLine === false ? 0 : $classStartLine - 1;
        $headerLines = array_slice($lines, 0, $headerLength);

        return implode('', [...$headerLines, ...$methodLines]);
    }

    /**
     * @return list<class-string>
     */
    private function usedDependencyClasses(ReflectionMethod $method, string $methodSource): array
    {
        $class = $method->getDeclaringClass();
        $constructor = $class->getConstructor();
        if ($constructor === null) {
            return [];
        }

        $namespaceRoot = $this->namespaceRoot($class);
        $classes = [];
        $constructorParameters = $constructor->getParameters();
        foreach ($constructorParameters as $parameter) {
            $type = $parameter->getType();
            $propertyAccess = '$this->' . $parameter->getName();
            $isUsed = str_contains($methodSource, $propertyAccess);

            if (!$isUsed || !$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $dependencyClass = $type->getName();
            $isProjectClass = str_starts_with($dependencyClass, $namespaceRoot);

            if ($isProjectClass && class_exists($dependencyClass)) {
                $classes[] = $dependencyClass;
            }
        }

        return $classes;
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private function namespaceRoot(ReflectionClass $class): string
    {
        $namespace = $class->getNamespaceName();
        $segments = explode('\\', $namespace);

        return $segments[0] . '\\';
    }

    /**
     * @param class-string $class
     */
    private function classSource(string $class): string
    {
        $reflectionClass = new ReflectionClass($class);
        $fileName = $reflectionClass->getFileName();
        if ($fileName === false) {
            return '';
        }

        $content = file_get_contents($fileName);

        return $content === false ? '' : $content;
    }
}
