--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollectionInterface;
use Illuminate\Support\Facades\Route as RouteFacade;

// Regression for issue #888: chained calls after Route::middleware(...) must not collapse
// to the array branch of the conditional return type. The setter form must return the route
// so subsequent ->withoutScopedBindings(), ->name(...), or RouteCollectionInterface::add()
// calls type-check.
function middleware_setter_variants_return_this(Route $route, ?string $nullable): void
{
    $_array = $route->middleware(['web']);
    /** @psalm-check-type-exact $_array = Route */

    $_string = $route->middleware('auth');
    /** @psalm-check-type-exact $_string = Route */

    // Variadic call form — the original reason `@psalm-variadic` lives on the stub.
    $_variadic = $route->middleware('auth', 'web');
    /** @psalm-check-type-exact $_variadic = Route */

    // A nullable argument stays chainable: the branch follows the argument count, not its type.
    $_nullable = $route->middleware($nullable);
    /** @psalm-check-type-exact $_nullable = Route */

    // No-arg getter form.
    $_get = $route->middleware();
    /** @psalm-check-type-exact $_get = array<array-key, string> */

    $_is_api = in_array('api', $route->middleware(), true);
}

// A subclass method declared `@return $this` can return the setter call: the branch is `$this`, not `static`.
class CustomRoute extends Route
{
    /** @return $this */
    public function secure(): static
    {
        return $this->middleware('auth');
    }
}

// The exact construct from the #888 reproducer title: chaining ->withoutScopedBindings()
// after ->middleware([...]). If middleware() collapses to array, the chained call raises
// InvalidMethodCall.
function middleware_then_without_scoped_bindings(Route $route): void
{
    $_chain = $route->middleware(['web'])->withoutScopedBindings();
    /** @psalm-check-type-exact $_chain = Route */
}

// Facade -> verb -> ->middleware([...]). The Route facade resolution path was flagged in
// the issue as a possible widening source; this pins the chain return type for that path.
function facade_chain_after_middleware(): void
{
    $_chain = RouteFacade::get('/test', fn () => 'ok')->middleware(['web']);
    /** @psalm-check-type-exact $_chain = Route */
}

// Passing the chain result to RouteCollectionInterface::add — the second concrete failure
// mode in #888. If middleware() collapses to array<array-key, string>, this raises
// InvalidArgument.
function pass_to_route_collection_add(RouteCollectionInterface $routes): Route
{
    return $routes->add(
        RouteFacade::get('/test', fn () => 'ok')->middleware(['web']),
    );
}
?>
--EXPECTF--
