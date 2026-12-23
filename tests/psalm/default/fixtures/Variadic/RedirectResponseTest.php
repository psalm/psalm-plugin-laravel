<?php declare(strict_types=1);

namespace App;

use Illuminate\Http\RedirectResponse;

/**
 * RedirectResponse::onlyInput() / exceptInput() have no formal parameters in
 * Laravel's source — all keys are read from func_get_args(). Without
 * @psalm-variadic, every call would be flagged TooManyArguments.
 */
function redirect_only_input_variadic(RedirectResponse $r): void
{
    $_none = $r->onlyInput();
                                                            

    $_single = $r->onlyInput('email'); \Psalm\Testing\assertType('RedirectResponse', $_none);
                                                              

    $_variadic = $r->onlyInput('email', 'password', 'remember'); \Psalm\Testing\assertType('RedirectResponse', $_single);
                                                                 \Psalm\Testing\assertType('RedirectResponse', $_variadic);
}

function redirect_except_input_variadic(RedirectResponse $r): void
{
    $_none = $r->exceptInput();
                                                            

    $_single = $r->exceptInput('password'); \Psalm\Testing\assertType('RedirectResponse', $_none);
                                                              

    $_variadic = $r->exceptInput('password', '_token', '_method'); \Psalm\Testing\assertType('RedirectResponse', $_single);
                                                                 \Psalm\Testing\assertType('RedirectResponse', $_variadic);
}
?>
