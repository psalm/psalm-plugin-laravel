--FILE--
<?php declare(strict_types=1);

use Illuminate\Routing\Redirector;

/** The service is `$abstract`, not the first written argument. */
function make_with_reordered_named_arguments(): void
{
    $_make = app()->make(parameters: [], abstract: Redirector::class);
    /** @psalm-check-type-exact $_make = Redirector */

    $_helper = app(parameters: [], abstract: Redirector::class);
    /** @psalm-check-type-exact $_helper = Redirector */

    // `resolve($name, $parameters)` and `get($id)` name the service parameter differently
    $_resolve = resolve(name: Redirector::class);
    /** @psalm-check-type-exact $_resolve = Redirector */

    $_resolveReordered = resolve(parameters: [], name: Redirector::class);
    /** @psalm-check-type-exact $_resolveReordered = Redirector */

    $_get = app()->get(id: Redirector::class);
    /** @psalm-check-type-exact $_get = Redirector */
}

/** Each entry point binds its own parameter name only: another method's name is an invalid call, not the service. */
function wrong_service_parameter_name_declines_on_app(): void
{
    $_helper = app(parameters: [], id: Redirector::class);
    /** @psalm-check-type-exact $_helper = mixed */
}

/** Psalm's own inference: no service argument binds the stub's template, hence `never`. */
function wrong_service_parameter_name_declines_on_make(): void
{
    $_make = app()->make(parameters: [], name: Redirector::class);
    /** @psalm-check-type-exact $_make = never */
}

function wrong_service_parameter_name_declines_on_get(): void
{
    $_get = app()->get(abstract: Redirector::class);
    /** @psalm-check-type-exact $_get = never */
}

function wrong_service_parameter_name_declines_on_resolve(): void
{
    $_resolve = resolve(abstract: Redirector::class);
    /** @psalm-check-type-exact $_resolve = mixed */
}
?>
--EXPECTF--
InvalidNamedArgument on line %d: Parameter $id does not exist on function app
NoValue on line %d: All possible types for this assignment were invalidated - This may be dead code
InvalidNamedArgument on line %d: Parameter $name does not exist on function Illuminate\Foundation\Application::make
NoValue on line %d: All possible types for this assignment were invalidated - This may be dead code
InvalidNamedArgument on line %d: Parameter $abstract does not exist on function Illuminate\Foundation\Application::get
TooFewArguments on line %d: Too few arguments for resolve - expecting name to be passed
InvalidNamedArgument on line %d: Parameter $abstract does not exist on function resolve
