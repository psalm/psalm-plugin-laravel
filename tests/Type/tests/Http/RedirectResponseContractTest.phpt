--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('13.37.0');
--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;

/**
 * Laravel 13.37 made RedirectResponse implement Responsable. The stub re-declares the class, so
 * stubs/13.37.0 restates the interface; the methods of the common stub still apply.
 */
function redirect_response_as_contract(RedirectResponse $r): Responsable
{
    $_kept = $r->onlyInput('email');
    /** @psalm-check-type-exact $_kept = RedirectResponse&static */

    return $r;
}
?>
--EXPECTF--
