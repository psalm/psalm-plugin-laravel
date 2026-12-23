<?php
// psalm-tester: requires laravel/framework >=13.37.0
declare(strict_types=1);

namespace App;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use function Psalm\Testing\assertType;

/**
 * Laravel 13.37 made RedirectResponse implement Responsable. The stub re-declares the class, so
 * stubs/13.37.0 restates the interface; the methods of the common stub still apply.
 */
function redirect_response_as_contract(RedirectResponse $r): Responsable
{
    $_kept = $r->onlyInput('email');
    assertType('RedirectResponse', $_kept);

    return $r;
}
?>
