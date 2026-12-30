<?php declare(strict_types=1);
// psalm-tester: requires vimeo/psalm >=7.59.0

namespace App\Sandbox\NamedArgumentContainerMethodWrongName;

use Illuminate\Routing\Redirector;

use function Psalm\Testing\assertType;

/**
 * Psalm's own inference: no service argument binds the template of Laravel's conditional return type, so the result is
 * the bound of the template, not the service. Before 7.59.0 Psalm infers `never` and reports NoValue.
 */
function wrong_service_parameter_name_declines_on_make(): void
{
    $_make = app()->make(parameters: [], name: Redirector::class); // error: InvalidNamedArgument "Parameter $name does not exist on function Illuminate\Foundation\Application::make"
    assertType('object', $_make);
}

function wrong_service_parameter_name_declines_on_get(): void
{
    $_get = app()->get(abstract: Redirector::class); // error: InvalidNamedArgument "Parameter $abstract does not exist on function Illuminate\Foundation\Application::get"
    assertType('object', $_get);
}
