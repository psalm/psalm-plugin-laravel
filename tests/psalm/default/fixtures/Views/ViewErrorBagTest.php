<?php declare(strict_types=1);

use Illuminate\Support\ViewErrorBag;

/**
 * `ViewErrorBag::__call()` forwards everything not declared on the class itself to the
 * default `MessageBag` via `getBag('default')`, mixed in through the CONTRACT
 * (`@mixin \Illuminate\Contracts\Support\MessageBag`). The contract omits several methods
 * the concrete bag actually has, so those are declared as explicit `@method` tags on the
 * stub instead of widening the mixin to the concrete class, which would suppress
 * UndefinedMagicMethod entirely.
 */
function view_error_bag_has_any_variadic(ViewErrorBag $errors): void
{
    $_single = $errors->hasAny('a');
                                                  

    $_variadic = $errors->hasAny('a', 'b'); \Psalm\Testing\assertType('bool', $_single);
                                                    

    $_array = $errors->hasAny(['a', 'b']); \Psalm\Testing\assertType('bool', $_variadic);
                                                  \Psalm\Testing\assertType('bool', $_array);
}

function view_error_bag_missing(ViewErrorBag $errors): void
{
    $_ = $errors->missing('a');
                                            

    $_multi = $errors->missing('a', 'b'); \Psalm\Testing\assertType('bool', $_);
                                                 

    // Runtime-valid per the concrete MessageBag: is_array(null) is false, so func_get_args()
    // is used and $key stays null, which has(null) below resolves via any(). Vendor's own
    // @param is `array<string>|string|null $key`, so the stub's first param must accept null
    // too, not just the tail.
    $_null = $errors->missing(null); \Psalm\Testing\assertType('bool', $_multi);
                                                 \Psalm\Testing\assertType('bool', $_null);
}

// Negative: unlike hasAny(), missing() is NOT variadic with a default on the concrete
// MessageBag — its one parameter is required (extras collected via func_get_args()), so a
// zero-argument call must keep reporting TooFewArguments rather than type-checking and
// fataling at runtime.
function view_error_bag_missing_requires_an_argument(ViewErrorBag $errors): void
{
    $errors->missing(); // error: TooFewArguments "Too few arguments for missing - expecting key to be passed"
}

// Negative: a genuinely undefined method must still report UndefinedMagicMethod, proving the
// mixin was kept at the contract rather than widened to the concrete MessageBag.
function view_error_bag_unknown_method_still_reports(ViewErrorBag $errors): void
{
    $errors->nopeNotAMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Support\ViewErrorBag::nopenotamethod does not exist"
}
?>
