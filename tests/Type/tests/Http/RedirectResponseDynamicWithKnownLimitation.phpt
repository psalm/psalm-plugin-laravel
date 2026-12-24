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

/**
 * Psalm asks no return-type provider for a first-class callable, so the closure returns `mixed`, and the sealed
 * class reports the name although Laravel serves it.
 */
function first_class_callable(RedirectResponse $r): mixed
{
    $callable = $r->withFoo(...);
    $_ = $callable(1);
    /** @psalm-check-type-exact $_ = mixed */
    return $_;
}

/**
 * A macro registered after boot is invisible to MacroHandler: under a `with*` name it is typed as the receiver and its
 * own signature is lost (`TooFewArguments` for a parameterless one), under any other name the sealed class reports it
 * (RedeclaredClassSealHandler).
 */
function post_boot_macros(RedirectResponse $r): RedirectResponse
{
    RedirectResponse::macro('withLateMacro', static fn(): int => 1);
    RedirectResponse::macro('lateMacro', static fn(): int => 1);
    $r->lateMacro();
    $_ = $r->withLateMacro();
    /** @psalm-check-type-exact $_ = RedirectResponse */
    return $_;
}

abstract class Sub extends RedirectResponse
{
    /** `parent::withFoo()` is a static call, which the provider does not serve; PHP routes it to `__call`. */
    public function viaParent(): mixed
    {
        return parent::withFoo(1);
    }
}
?>
--EXPECTF--
UndefinedMagicMethod on line %d: Magic method Illuminate\Http\RedirectResponse::withfoo does not exist
UndefinedMagicMethod on line %d: Magic method Illuminate\Http\RedirectResponse::latemacro does not exist
TooFewArguments on line %d: Too few arguments for Illuminate\Http\RedirectResponse::withlatemacro - expecting value to be passed
UndefinedMagicMethod on line %d: Magic method Illuminate\Http\RedirectResponse::withfoo does not exist
