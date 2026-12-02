<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Service;

use Danilovl\PageAuditBundle\Service\PageAuditControllerReflector;
use Danilovl\PageAuditBundle\Tests\Unit\Support\PageAuditServiceRouterTrait;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use Symfony\Component\Routing\RouterInterface;

class PageAuditControllerReflectorTest extends TestCase
{
    use PageAuditServiceRouterTrait;

    private PageAuditControllerReflector $reflector;

    protected function setUp(): void
    {
        $router = $this->createRouter();
        $this->reflector = new PageAuditControllerReflector($router);
    }

    #[DataProvider('provideMethodIsResolvedCases')]
    public function testMethodIsResolved(string $routeName, string $expected): void
    {
        $method = $this->reflector->method($routeName);

        $this->assertNotNull($method);
        $this->assertSame($expected, $method->getName());
    }

    #[DataProvider('provideMethodIsMissingCases')]
    public function testMethodIsMissing(string $routeName): void
    {
        $method = $this->reflector->method($routeName);
        $parameters = $this->reflector->parameters($routeName);
        $source = $this->reflector->source($routeName);

        $this->assertNull($method);
        $this->assertSame([], $parameters);
        $this->assertSame('', $source);
    }

    public function testMethodIsCached(): void
    {
        $collection = $this->createRouteCollection();
        $router = $this->createMock(RouterInterface::class);
        $router->expects($this->exactly(2))
            ->method('getRouteCollection')
            ->willReturn($collection);
        $reflector = new PageAuditControllerReflector($router);

        $firstMethod = $reflector->method('fixture_list');
        $secondMethod = $reflector->method('fixture_list');
        $reflector->method('unknown');
        $reflector->method('unknown');

        $this->assertSame($firstMethod, $secondMethod);
    }

    public function testParametersOfMethod(): void
    {
        $parameters = $this->reflector->parameters('fixture_list');

        $names = array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters);
        $this->assertSame(['request', 'page', 'status', 'filter'], $names);
    }

    public function testSourceHasUsedDependency(): void
    {
        $source = $this->reflector->source('fixture_list');

        $this->assertStringContainsString('public function list(', $source);
        $this->assertStringContainsString("getString('sort')", $source);
        $this->assertStringContainsString('class PageAuditFixtureListService', $source);
        $this->assertStringNotContainsString('class PageAuditFixtureUnusedService', $source);
        $this->assertStringNotContainsString('public function create(', $source);
    }

    public function testSourceWithoutDependencies(): void
    {
        $source = $this->reflector->source('fixture_create');

        $this->assertStringContainsString('public function create(', $source);
        $this->assertStringNotContainsString('class PageAuditFixtureListService', $source);
    }

    public function testSourceIsCached(): void
    {
        $firstSource = $this->reflector->source('fixture_json');
        $secondSource = $this->reflector->source('fixture_json');

        $this->assertSame($firstSource, $secondSource);
        $this->assertStringContainsString('class PageAuditFixtureUnusedService', $firstSource);
    }

    public static function provideMethodIsResolvedCases(): Generator
    {
        yield 'double colon' => ['fixture_list', 'list'];
        yield 'single colon' => ['fixture_single_colon', 'required'];
        yield 'invokable' => ['fixture_invoke', '__invoke'];
    }

    public static function provideMethodIsMissingCases(): Generator
    {
        yield 'unknown route' => ['unknown'];
        yield 'missing method' => ['fixture_missing_method'];
        yield 'missing class' => ['fixture_missing_class'];
        yield 'not a string' => ['fixture_closure'];
    }
}
