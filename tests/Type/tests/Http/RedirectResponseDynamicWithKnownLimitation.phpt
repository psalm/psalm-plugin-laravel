--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\RedirectResponseDynamicWithKnownLimitation;

use Illuminate\Http\RedirectResponse;

// Gaps of RedirectWithMethodProvider (its docblock and docs/contributing/decisions.md).

/** `__call` receives `['value' => 1]`, so `$parameters[0]` is undefined at runtime: accepted here. */
function named_argument(RedirectResponse $r): RedirectResponse
{
    return $r->withFoo(value: 1);
}

/** Psalm asks no return-type provider for a first-class callable, so the closure returns `mixed`. */
function first_class_callable(RedirectResponse $r): mixed
{
    $callable = $r->withFoo(...);
    $_ = $callable(1);
    /** @psalm-check-type-exact $_ = mixed */
    return $_;
}
?>
--EXPECTF--
