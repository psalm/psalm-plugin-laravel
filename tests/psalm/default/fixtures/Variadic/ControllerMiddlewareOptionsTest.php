<?php declare(strict_types=1);

namespace App;

use Illuminate\Routing\ControllerMiddlewareOptions;

/**
 * ControllerMiddlewareOptions::only() / except() mirror the resource registration
 * pattern — variadic method names via func_get_args().
 */
function middleware_only_variadic(ControllerMiddlewareOptions $opts): void
{
    $_variadic = $opts->only('show', 'edit');
                                                                           

    $_array = $opts->only(['show', 'edit']); \Psalm\Testing\assertType('ControllerMiddlewareOptions', $_variadic);
                                                                        

    $_single = $opts->only('show'); \Psalm\Testing\assertType('ControllerMiddlewareOptions', $_array);
                                                                          \Psalm\Testing\assertType('ControllerMiddlewareOptions', $_single);
}

function middleware_except_variadic(ControllerMiddlewareOptions $opts): void
{
    $_variadic = $opts->except('destroy', 'update');
                                                                           

    $_array = $opts->except(['destroy']); \Psalm\Testing\assertType('ControllerMiddlewareOptions', $_variadic);
                                                                        

    $_single = $opts->except('destroy'); \Psalm\Testing\assertType('ControllerMiddlewareOptions', $_array);
                                                                          \Psalm\Testing\assertType('ControllerMiddlewareOptions', $_single);
}
?>
