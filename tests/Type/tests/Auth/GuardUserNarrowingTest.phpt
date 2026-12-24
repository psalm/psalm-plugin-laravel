--ARGS--
--no-progress --no-diff --config=./tests/Type/app/psalm.xml
--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;

function _if(): void
{
    if (auth('web')->check()) {
        $_then = auth('web')->user();
        /** @psalm-check-type-exact $_then = User */
    } else {
        $_else = auth('web')->user();
        /** @psalm-check-type-exact $_else = User|null */
    }

    $_after = auth('web')->user();
    /** @psalm-check-type-exact $_after = User|null */

    if (auth('web')->guest()) {
        $_guest = auth('web')->user();
        /** @psalm-check-type-exact $_guest = User|null */
    } else {
        $_authenticated = auth('web')->user();
        /** @psalm-check-type-exact $_authenticated = User */
    }

    if (!auth('web')->check()) {
        $_negated = auth('web')->user();
        /** @psalm-check-type-exact $_negated = User|null */
    } else {
        $_negatedElse = auth('web')->user();
        /** @psalm-check-type-exact $_negatedElse = User */
    }

    if (auth('api')->check()) {
        $_otherGuard = auth('web')->user();
        /** @psalm-check-type-exact $_otherGuard = User|null */
    }
}

/** The Blade compilation of `@auth('web')` / `@guest('web') ... @else`. */
function _compiledBlade(): void
{
    if (auth()->guard('web')->check()) {
        $_auth = auth('web')->user();
        /** @psalm-check-type-exact $_auth = User */
    }

    if (auth()->guard('web')->guest()) {
        $_guest = auth('web')->user();
        /** @psalm-check-type-exact $_guest = User|null */
    } else {
        $_viaGuard = auth()->guard('web')->user();
        /** @psalm-check-type-exact $_viaGuard = User */
        $_viaFacade = Auth::guard('web')->user();
        /** @psalm-check-type-exact $_viaFacade = User */
    }
}

/** Each later branch runs only when every earlier condition was false, the `elseif` condition included. */
function _elseif(): void
{
    if (auth('api')->guest()) {
        $_a = auth('api')->user();
        /** @psalm-check-type-exact $_a = User|null */
    } elseif (auth('api')->user()->getAuthIdentifierName() !== '' && auth('web')->check()) {
        $_b = [auth('api')->user(), auth('web')->user()];
        /** @psalm-check-type-exact $_b = list{User, User} */
    } else {
        $_c = [auth('api')->user(), auth('web')->user()];
        /** @psalm-check-type-exact $_c = list{User, User|null} */
    }
}

/** The default form matches the default form only: the default guard can be switched at runtime. */
function _defaultGuard(): void
{
    if (auth()->check()) {
        $_helper = auth()->user();
        /** @psalm-check-type-exact $_helper = User */
        $_facade = Auth::user();
        /** @psalm-check-type-exact $_facade = User */
        $_guard = auth()->guard()->user();
        /** @psalm-check-type-exact $_guard = User */
        $_named = auth('web')->user();
        /** @psalm-check-type-exact $_named = User|null */
    }

    if (Auth::guest()) {
        $_guest = auth()->user();
        /** @psalm-check-type-exact $_guest = User|null */
    } else {
        $_else = auth()->user();
        /** @psalm-check-type-exact $_else = User */
    }

    if (auth('web')->check()) {
        $_default = auth()->user();
        /** @psalm-check-type-exact $_default = User|null */
    }
}

/** Only `if` statements narrow. */
function _expressions(): void
{
    $_ternary = auth('web')->check() ? auth('web')->user() : 'guest';
    /** @psalm-check-type-exact $_ternary = User|'guest'|null */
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
        /** @psalm-check-type-exact $_flag = User|null */
    }

    if (auth('web')->check() && $session->logout()) {
        $_loggedOutInCondition = auth('web')->user();
        /** @psalm-check-type-exact $_loggedOutInCondition = User|null */
    }
}

/** What the condition proved does not outlive a login, a logout, a guard switch, a loop iteration or a function boundary. */
function _invalidated(): void
{
    if (auth('web')->check()) {
        auth('web')->logout();
        $_afterLogout = auth('web')->user();
        /** @psalm-check-type-exact $_afterLogout = User|null */
    }

    if (auth('web')->check()) {
        $_before = auth('web')->user();
        /** @psalm-check-type-exact $_before = User */
        auth('web')->setUser(new User());
        $_afterSetUser = auth('web')->user();
        /** @psalm-check-type-exact $_afterSetUser = User|null */
    }

    if (auth()->check()) {
        Auth::shouldUse('api');
        $_afterSwitch = auth()->user();
        /** @psalm-check-type-exact $_afterSwitch = User|null */
    }

    if (auth('web')->check()) {
        // read before login() runs, so it is still proven
        auth('web')->login(auth('web')->user());
    }

    if (auth('web')->check()) {
        foreach ([1, 2] as $_i) {
            $_inLoop = auth('web')->user();
            /** @psalm-check-type-exact $_inLoop = User|null */
            auth('web')->logout();
        }
    }

    if (auth('web')->check()) {
        // a closure can run after a logout, so its body keeps the null
        $_fromClosure = static fn(): string => auth('web')->user()->getAuthIdentifierName();
    }

    if (auth('web')->check()) {
        (static function (): void {
            auth('web')->logout();
        })();
        $_afterInvokedClosure = auth('web')->user();
        /** @psalm-check-type-exact $_afterInvokedClosure = User|null */
    }
}

?>
--EXPECTF--
PossiblyNullReference on line %d: Cannot call method getAuthIdentifierName on possibly null value
