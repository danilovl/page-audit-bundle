<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Support;

use Danilovl\PageAuditBundle\Tests\Unit\Service\Fixture\PageAuditFixtureController;
use Symfony\Component\Routing\{
    Route,
    RouteCollection,
    RouterInterface
};

trait PageAuditServiceRouterTrait
{
    private function createRouteCollection(): RouteCollection
    {
        $controller = PageAuditFixtureController::class;
        $controllers = [
            'fixture_list' => $controller . '::list',
            'fixture_create' => $controller . '::create',
            'fixture_required' => $controller . '::required',
            'fixture_form' => $controller . '::form',
            'fixture_json' => $controller . '::json',
            'fixture_single_colon' => $controller . ':required',
            'fixture_invoke' => $controller,
            'fixture_missing_method' => $controller . '::missing',
            'fixture_missing_class' => 'App\Missing\Controller::index'
        ];

        $collection = new RouteCollection;
        foreach ($controllers as $name => $controllerName) {
            $path = '/' . $name;
            $route = new Route($path, ['_controller' => $controllerName]);
            $collection->add($name, $route);
        }

        $closureRoute = new Route('/closure', ['_controller' => 42]);
        $collection->add('fixture_closure', $closureRoute);

        return $collection;
    }

    private function createRouter(): RouterInterface
    {
        $collection = $this->createRouteCollection();
        $router = $this->createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($collection);

        return $router;
    }
}
