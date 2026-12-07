--FILE--
<?php declare(strict_types=1);

use Illuminate\Routing\Route;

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
    /** @psalm-check-type-exact $_named = Route */
}

function getter_and_setter(Route $route): void
{
    $_get = $route->domain();
    /** @psalm-check-type-exact $_get = string|null */

    $_explicit_null = $route->domain(null);
    /** @psalm-check-type-exact $_explicit_null = string|null */

    $_set = $route->domain('api.example.com');
    /** @psalm-check-type-exact $_set = Route */
}

function backed_enum_argument(Route $route): void
{
    $_set = $route->domain(RouteDomainEnum::Api);
    /** @psalm-check-type-exact $_set = Route */

    $_chained = $route->domain(RouteDomainEnum::Api)->name('x');
    /** @psalm-check-type-exact $_chained = Route */
}

function nullable_variable_argument(Route $route, ?string $domain): void
{
    $_result = $route->domain($domain);
    /** @psalm-check-type-exact $_result = Illuminate\Routing\Route|null|string */
}

/** A first-class callable binds `TDomain` per call, so each call picks its own branch. */
function first_class_callable(Route $route): void
{
    $fn = $route->domain(...);

    $_set = $fn('api.example.com');
    /** @psalm-check-type-exact $_set = Route */

    $_get = $fn();
    /** @psalm-check-type-exact $_get = string|null */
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
    /** @psalm-check-type-exact $_result = string */
}

/**
 * A possibly-empty unpack may call the getter (`$args = []`) or the setter, so both branches are kept.
 *
 * @param list<string> $args
 */
function domain_possibly_empty_unpack(Route $route, array $args): void
{
    $_result = $route->domain(...$args);
    /** @psalm-check-type-exact $_result = Route|null|string */
}
?>
--EXPECTF--
