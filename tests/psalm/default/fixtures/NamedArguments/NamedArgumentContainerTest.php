<?php declare(strict_types=1);

use Illuminate\Routing\Redirector;
use function Psalm\Testing\assertType;

/** The service is `$abstract`, not the first written argument. */
function make_with_reordered_named_arguments(): void
{
    $_make = app()->make(parameters: [], abstract: Redirector::class);
    assertType('Redirector', $_make);

    $_helper = app(parameters: [], abstract: Redirector::class);
    assertType('Redirector', $_helper);

    // `resolve($name, $parameters)` and `get($id)` name the service parameter differently
    $_resolve = resolve(name: Redirector::class);
    assertType('Redirector', $_resolve);

    $_resolveReordered = resolve(parameters: [], name: Redirector::class);
    assertType('Redirector', $_resolveReordered);

    $_get = app()->get(id: Redirector::class);
    assertType('Redirector', $_get);
}

/** Each entry point binds its own parameter name only: another method's name is an invalid call, not the service. */
function wrong_service_parameter_name_declines_on_app(): void
{
    $_helper = app(parameters: [], id: Redirector::class); // error: InvalidNamedArgument "Parameter $id does not exist on function app"
    assertType('mixed', $_helper);
}

function wrong_service_parameter_name_declines_on_resolve(): void
{
    $_resolve = resolve(abstract: Redirector::class); // error: TooFewArguments "Too few arguments for resolve - expecting name to be passed", InvalidNamedArgument "Parameter $abstract does not exist on function resolve"
    assertType('mixed', $_resolve);
}
?>
