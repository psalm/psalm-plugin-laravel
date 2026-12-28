<?php declare(strict_types=1);

namespace App;

use Illuminate\Http\RedirectResponse;
use function Psalm\Testing\assertType;

/**
 * RedirectResponse::onlyInput() / exceptInput() have no formal parameters in
 * Laravel's source — all keys are read from func_get_args(). Without
 * @psalm-variadic, every call would be flagged TooManyArguments.
 */
function redirect_only_input_variadic(RedirectResponse $r): void
{
    $_none = $r->onlyInput();

    $_single = $r->onlyInput('email');
    assertType('RedirectResponse', $_none);

    $_variadic = $r->onlyInput('email', 'password', 'remember');
    assertType('RedirectResponse', $_single);
    assertType('RedirectResponse', $_variadic);
}

function redirect_except_input_variadic(RedirectResponse $r): void
{
    $_none = $r->exceptInput();

    $_single = $r->exceptInput('password');
    assertType('RedirectResponse', $_none);

    $_variadic = $r->exceptInput('password', '_token', '_method');
    assertType('RedirectResponse', $_single);
    assertType('RedirectResponse', $_variadic);
}
?>
