<?php declare(strict_types=1);

use Illuminate\Routing\Route;
use function Psalm\Testing\assertType;

// domain() is get-or-set: a null arg reads the domain (string|null), any other arg
// sets it and returns the route for chaining.

enum RouteDomainEnum: string
{
    case Api = 'api.example.com';
}

/**
 * The reported shape (#1929): the setter result must stay a Route, not `$this|string|null`.
 */
function reported_chain(Route $route): void
{
    $_named = $route->domain('api.example.com')->name('x');
    assertType('Route', $_named);
}

function getter_and_setter(Route $route): void
{
    $_get = $route->domain();

    $_explicit_null = $route->domain(null);
    assertType('string|null', $_get);

    $_set = $route->domain('api.example.com');
    assertType('string|null', $_explicit_null);
    assertType('Route', $_set);
}

function backed_enum_argument(Route $route): void
{
    $_set = $route->domain(RouteDomainEnum::Api);

    $_chained = $route->domain(RouteDomainEnum::Api)->name('x');
    assertType('Route', $_set);
    assertType('Route', $_chained);
}

function nullable_variable_argument(Route $route, ?string $domain): void
{
    $_result = $route->domain($domain);
    assertType('Illuminate\\Routing\\Route|null|string', $_result);
}

/** A first-class callable binds `TDomain` per call, so each call picks its own branch. */
function first_class_callable(Route $route): void
{
    $fn = $route->domain(...);

    $_set = $fn('api.example.com');

    $_get = $fn();
    assertType('Route', $_set);
    assertType('string|null', $_get);
}

/** A subclass override with a native-only return resolves to that return, not the inherited conditional. */
class RouteDomainChildRoute extends Route
{
    #[\Override]
    public function domain($domain = null): string
    {
        return 'child';
    }
}

function subclass_native_return(RouteDomainChildRoute $child): void
{
    $_result = $child->domain('x');
    assertType('string', $_result);
}

/**
 * A possibly-empty unpack may call the getter (`$args = []`) or the setter, so both branches are kept.
 *
 * @param list<string> $args
 */
function domain_possibly_empty_unpack(Route $route, array $args): void
{
    $_result = $route->domain(...$args);
    assertType('Route|null|string', $_result);
}
?>
