<?php declare(strict_types=1);

namespace App;

use Illuminate\Routing\ControllerMiddlewareOptions;
use function Psalm\Testing\assertType;

/**
 * ControllerMiddlewareOptions::only() / except() mirror the resource registration
 * pattern — variadic method names via func_get_args().
 */
function middleware_only_variadic(ControllerMiddlewareOptions $opts): void
{
    $_variadic = $opts->only('show', 'edit');

    $_array = $opts->only(['show', 'edit']);
    assertType('ControllerMiddlewareOptions', $_variadic);

    $_single = $opts->only('show');
    assertType('ControllerMiddlewareOptions', $_array);
    assertType('ControllerMiddlewareOptions', $_single);
}

function middleware_except_variadic(ControllerMiddlewareOptions $opts): void
{
    $_variadic = $opts->except('destroy', 'update');

    $_array = $opts->except(['destroy']);
    assertType('ControllerMiddlewareOptions', $_variadic);

    $_single = $opts->except('destroy');
    assertType('ControllerMiddlewareOptions', $_array);
    assertType('ControllerMiddlewareOptions', $_single);
}
?>
