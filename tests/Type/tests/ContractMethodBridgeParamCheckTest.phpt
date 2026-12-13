--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Contracts\Foundation\Application;

/**
 * Guard: a bridged method keeps the CONCRETE's real param signature — arg-checking
 * stays live. useEnvironmentPath() with no arg (required $path) must raise
 * TooFewArguments, proving the bridged id resolves to real concrete storage, not a
 * widened/empty signature. #1108.
 */
function param_check(Application $app): void
{
    $app->useEnvironmentPath();
}
?>
--EXPECTF--
TooFewArguments on line %d: Too few arguments for Illuminate\Contracts\Foundation\Application::useEnvironmentPath - expecting path to be passed
