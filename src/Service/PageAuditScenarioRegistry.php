<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\Attribute\PageAudit;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditRun,
    PageAuditScenario
};
use Danilovl\PageAuditBundle\Scenario\PageAuditScenarioInterface;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\RouterInterface;

class PageAuditScenarioRegistry
{
    /**
     * @var array<string, PageAuditScenario>|null
     */
    private ?array $attributeScenarios = null;

    /**
     * @var array<string, PageAuditScenarioInterface>|null
     */
    private ?array $classScenarios = null;

    /**
     * @var array<string, PageAuditScenario|null>
     */
    private array $createdScenarios = [];

    /**
     * @param iterable<PageAuditScenarioInterface> $scenarios
     */
    public function __construct(
        private readonly RouterInterface $router,
        private readonly PageAuditControllerReflector $pageAuditControllerReflector,
        private readonly PageAuditScenarioRunner $pageAuditScenarioRunner,
        #[AutowireIterator(PageAuditScenarioInterface::TAG)]
        private readonly iterable $scenarios = []
    ) {}

    public function get(string $route, PageAuditRun $run): ?PageAuditScenario
    {
        $attributeScenarios = $this->attributeScenarios();
        $attributeScenario = $attributeScenarios[$route] ?? null;
        if ($attributeScenario !== null) {
            return $attributeScenario;
        }

        $classScenarios = $this->classScenarios();
        $classScenario = $classScenarios[$route] ?? null;
        if ($classScenario === null) {
            return null;
        }

        $key = $run->id . ' ' . $route;
        if (!array_key_exists($key, $this->createdScenarios)) {
            $this->createdScenarios[$key] = $this->pageAuditScenarioRunner->run($classScenario, $run);
        }

        return $this->createdScenarios[$key];
    }

    public function hasClassScenario(string $route): bool
    {
        $classScenarios = $this->classScenarios();

        return isset($classScenarios[$route]);
    }

    public function isSkipped(string $route): bool
    {
        $attributeScenarios = $this->attributeScenarios();
        $scenario = $attributeScenarios[$route] ?? null;

        return $scenario !== null && $scenario->isSkipped;
    }

    public function findByFormId(string $formId, PageAuditRun $run): ?PageAuditScenario
    {
        $routes = $this->routes();
        foreach ($routes as $route) {
            $scenario = $this->get($route, $run);

            if ($scenario !== null && $scenario->formId === $formId) {
                return $scenario;
            }
        }

        return null;
    }

    public function count(): int
    {
        $routes = $this->routes();

        return count($routes);
    }

    /**
     * @return list<string>
     */
    private function routes(): array
    {
        $attributeScenarios = $this->attributeScenarios();
        $classScenarios = $this->classScenarios();
        $routes = [...array_keys($attributeScenarios), ...array_keys($classScenarios)];
        $uniqueRoutes = array_unique($routes);

        return array_values($uniqueRoutes);
    }

    /**
     * @return array<string, PageAuditScenarioInterface>
     */
    private function classScenarios(): array
    {
        if ($this->classScenarios !== null) {
            return $this->classScenarios;
        }

        $this->classScenarios = [];
        foreach ($this->scenarios as $scenario) {
            $route = $scenario->getRoute();
            $this->classScenarios[$route] = $scenario;
        }

        return $this->classScenarios;
    }

    /**
     * @return array<string, PageAuditScenario>
     */
    private function attributeScenarios(): array
    {
        if ($this->attributeScenarios !== null) {
            return $this->attributeScenarios;
        }

        $this->attributeScenarios = [];
        $routes = $this->router->getRouteCollection()->all();
        $routeNames = array_keys($routes);
        foreach ($routeNames as $routeName) {
            $method = $this->pageAuditControllerReflector->method($routeName);
            $attribute = $method === null ? null : $this->attribute($method);
            if ($attribute !== null) {
                $this->attributeScenarios[$routeName] = PageAuditScenario::fromAttribute($routeName, $attribute);
            }
        }

        return $this->attributeScenarios;
    }

    private function attribute(ReflectionMethod $method): ?PageAudit
    {
        $attributes = $method->getAttributes(PageAudit::class);
        if ($attributes === []) {
            $attributes = $method->getDeclaringClass()->getAttributes(PageAudit::class);
        }

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }
}
