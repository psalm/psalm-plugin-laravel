--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Contracts\Foundation\Application;

/**
 * Guard: a bridged method keeps the CONCRETE's real param signature — arg-checking
 * stays live. useEnvironmentPath() with no arg (required $path) must raise
 * TooFewArguments expecting `path`: the contract does not declare the method, so the
 * parameter can only come from the CONCRETE's real signature, not a widened/empty one.
 * The issue names the contract the call is typed on. #1108.
 */
function param_check(Application $app): void
{
    $app->useEnvironmentPath();
}
?>
--EXPECTF--
TooFewArguments on line %d: Too few arguments for Illuminate\Contracts\Foundation\Application::useEnvironmentPath - expecting path to be passed
