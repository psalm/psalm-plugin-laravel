<?php declare(strict_types=1);

namespace App;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;

function _if(): void
{
    if (auth('web')->check()) {
        $_then = auth('web')->user();
                                                     \Psalm\Testing\assertType('User', $_then);
    } else {
        $_else = auth('web')->user();
                                                          \Psalm\Testing\assertType('User|null', $_else);
    }

    $_after = auth('web')->user();
                                                      

    if (auth('web')->guest()) {
        $_guest = auth('web')->user();
                                                           \Psalm\Testing\assertType('User|null', $_guest);
    } else {
        $_authenticated = auth('web')->user();
                                                              \Psalm\Testing\assertType('User', $_authenticated);
    } \Psalm\Testing\assertType('User|null', $_after);

    if (!auth('web')->check()) {
        $_negated = auth('web')->user();
                                                             \Psalm\Testing\assertType('User|null', $_negated);
    } else {
        $_negatedElse = auth('web')->user();
                                                            \Psalm\Testing\assertType('User', $_negatedElse);
    }

    if (auth('api')->check()) {
        $_otherGuard = auth('web')->user();
                                                                \Psalm\Testing\assertType('User|null', $_otherGuard);
    }
}

/** The Blade compilation of `@auth('web')` / `@guest('web') ... @else`. */
function _compiledBlade(): void
{
    if (auth()->guard('web')->check()) {
        $_auth = auth('web')->user();
                                                     \Psalm\Testing\assertType('User', $_auth);
    }

    if (auth()->guard('web')->guest()) {
        $_guest = auth('web')->user();
                                                           \Psalm\Testing\assertType('User|null', $_guest);
    } else {
        $_viaGuard = auth()->guard('web')->user();
                                                        
        $_viaFacade = Auth::guard('web')->user(); \Psalm\Testing\assertType('User', $_viaGuard);
                                                          \Psalm\Testing\assertType('User', $_viaFacade);
    }
}

/** Each later branch runs only when every earlier condition was false, the `elseif` condition included. */
function _elseif(): void
{
    if (auth('api')->guest()) {
        $_a = auth('api')->user();
                                                       \Psalm\Testing\assertType('User|null', $_a);
    } elseif (auth('api')->user()->getAuthIdentifierName() !== '' && auth('web')->check()) {
        $_b = [auth('api')->user(), auth('web')->user()];
                                                              \Psalm\Testing\assertType('list{User, User}', $_b);
    } else {
        $_c = [auth('api')->user(), auth('web')->user()];
                                                                   \Psalm\Testing\assertType('list{User, User|null}', $_c);
    }
}

/** The default form matches the default form only: the default guard can be switched at runtime. */
function _defaultGuard(): void
{
    if (auth()->check()) {
        $_helper = auth()->user();
                                                      
        $_facade = Auth::user(); \Psalm\Testing\assertType('User', $_helper);
                                                      
        $_guard = auth()->guard()->user(); \Psalm\Testing\assertType('User', $_facade);
                                                     
        $_named = auth('web')->user(); \Psalm\Testing\assertType('User', $_guard);
                                                           \Psalm\Testing\assertType('User|null', $_named);
    }

    if (Auth::guest()) {
        $_guest = auth()->user();
                                                           \Psalm\Testing\assertType('User|null', $_guest);
    } else {
        $_else = auth()->user();
                                                     \Psalm\Testing\assertType('User', $_else);
    }

    if (auth('web')->check()) {
        $_default = auth()->user();
                                                             \Psalm\Testing\assertType('User|null', $_default);
    }
}

/** Only `if` statements narrow. */
function _expressions(): void
{
    $_ternary = auth('web')->check() ? auth('web')->user() : 'guest';
                                                                 \Psalm\Testing\assertType('User|\'guest\'|null', $_ternary);
}

final class FeatureFlags
{
    public function guard(string $_name): self
    {
        return $this;
    }

    public function check(): bool
    {
        return true;
    }
}

final class Session
{
    public function logout(): bool
    {
        return true;
    }
}

/** A `check()` that is not Laravel's auth, or a condition that logs out, proves nothing. */
function _notProven(FeatureFlags $flags, Session $session): void
{
    if ($flags->guard('web')->check()) {
        $_flag = auth('web')->user();
                                                          \Psalm\Testing\assertType('User|null', $_flag);
    }

    if (auth('web')->check() && $session->logout()) {
        $_loggedOutInCondition = auth('web')->user();
                                                                          \Psalm\Testing\assertType('User|null', $_loggedOutInCondition);
    }
}

/** What the condition proved does not outlive a login, a logout, a guard switch, a loop iteration or a function boundary. */
function _invalidated(): void
{
    if (auth('web')->check()) {
        auth('web')->logout();
        $_afterLogout = auth('web')->user();
                                                                 \Psalm\Testing\assertType('User|null', $_afterLogout);
    }

    if (auth('web')->check()) {
        $_before = auth('web')->user();
                                                      
        auth('web')->setUser(new User()); \Psalm\Testing\assertType('User', $_before);
        $_afterSetUser = auth('web')->user();
                                                                  \Psalm\Testing\assertType('User|null', $_afterSetUser);
    }

    if (auth()->check()) {
        Auth::shouldUse('api');
        $_afterSwitch = auth()->user();
                                                                 \Psalm\Testing\assertType('User|null', $_afterSwitch);
    }

    if (auth('web')->check()) {
        // read before login() runs, so it is still proven
        auth('web')->login(auth('web')->user());
    }

    if (auth('web')->check()) {
        foreach ([1, 2] as $_i) {
            $_inLoop = auth('web')->user();
                                                               
            auth('web')->logout(); \Psalm\Testing\assertType('User|null', $_inLoop);
        }
    }

    if (auth('web')->check()) {
        // a closure can run after a logout, so its body keeps the null
        $_fromClosure = static fn(): string => auth('web')->user()->getAuthIdentifierName(); // error: PossiblyNullReference "Cannot call method getAuthIdentifierName on possibly null value"
    }

    if (auth('web')->check()) {
        (static function (): void {
            auth('web')->logout();
        })();
        $_afterInvokedClosure = auth('web')->user();
                                                                         \Psalm\Testing\assertType('User|null', $_afterInvokedClosure);
    }
}

?>
