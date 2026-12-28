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

/** Each branch or right operand runs only on one outcome of the condition before it. */
function _ternary(): void
{
    $_check = auth('web')->check() ? auth('web')->user() : 'guest';
    /** @psalm-check-type-exact $_check = User|'guest' */
    $_checkElse = auth('web')->check() ? 'user' : auth('web')->user();
    /** @psalm-check-type-exact $_checkElse = User|'user'|null */
    $_guest = auth('web')->guest() ? 'guest' : auth('web')->user();
    /** @psalm-check-type-exact $_guest = User|'guest' */
    $_short = auth('web')->guest() ?: auth('web')->user();
    /** @psalm-check-type-exact $_short = User|true */
    $_default = Auth::check() ? auth()->user() : 'guest';
    /** @psalm-check-type-exact $_default = User|'guest' */
    $_nested = auth('web')->check() ? (auth('api')->guest() ? 'guest' : [auth('web')->user(), auth('api')->user()]) : 'guest';
    /** @psalm-check-type-exact $_nested = 'guest'|list{User, User} */
    $_otherGuard = auth('api')->check() ? auth('web')->user() : 'guest';
    /** @psalm-check-type-exact $_otherGuard = User|'guest'|null */
    $_afterLogout = auth('web')->check() && $_check !== 'guest' ? [auth('web')->logout(), auth('web')->user()] : 'guest';
    /** @psalm-check-type-exact $_afterLogout = 'guest'|list{void, User|null} */
}

/** @return list<bool> */
function _operands(bool $flag): array
{
    auth('web')->check() && auth('web')->user()->save();

    if (auth('web')->guest() || auth('web')->user()->getKey() === 1) {
        return [];
    }

    foreach ([1, 2] as $_i) {
        echo auth('web')->check() && auth('web')->user()->getKey() === 1;
    }

    return [
        auth('web')->check() && auth('web')->user()->getKey() === 1,
        auth('web')->guest() || auth('web')->user()->getKey() === 1,
        (auth()->check() and auth()->user()->getKey() === 1),
        (auth()->guest() or auth()->user()->getKey() === 1),
        auth('web')->check() && $flag && auth('web')->user()->getKey() === 1,
        !(!auth('web')->check() || auth('web')->user()->getKey() === 1),
        (static fn(): bool => auth('web')->check() && auth('web')->user()->getKey() === 1)(),
    ];
}

/** @return list<bool> */
function _operandsNotProven(bool $flag): array
{
    return [
        auth('web')->check() || auth('web')->user()->getAuthPassword() === '',
        auth('web')->guest() && auth('web')->user()->getAuthPassword() === '',
        ($flag || auth('web')->check()) && auth('web')->user()->getAuthPassword() === '',
        auth('api')->check() && auth('web')->user()->getAuthPassword() === '',
        auth('web')->check() && auth('web')->loginUsingId(1) !== false && auth('web')->user()->getAuthPassword() === '',
        auth('web')->guest() || (new Session())->logout() || auth('web')->user()->getAuthPassword() === '',
        auth()->check() && (new Session())->shouldUse('api') && auth()->user()->getAuthPassword() === '',
    ];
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
    public function shouldUse(string $_guard): bool
    {
        return true;
    }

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

    if (auth('web')->check()) {
        auth()->forgetGuards();
        $_afterForgetGuards = auth('web')->user();
        /** @psalm-check-type-exact $_afterForgetGuards = User|null */
    }

    $_ternaryForgetGuards = auth('web')->check() ? [auth()->forgetGuards(), auth('web')->user()][1] : 'guest';
    /** @psalm-check-type-exact $_ternaryForgetGuards = User|'guest'|null */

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
PossiblyNullReference on line %d: Cannot call method getAuthPassword on possibly null value
PossiblyNullReference on line %d: Cannot call method getAuthPassword on possibly null value
PossiblyNullReference on line %d: Cannot call method getAuthPassword on possibly null value
PossiblyNullReference on line %d: Cannot call method getAuthPassword on possibly null value
PossiblyNullReference on line %d: Cannot call method getAuthPassword on possibly null value
PossiblyNullReference on line %d: Cannot call method getAuthPassword on possibly null value
PossiblyNullReference on line %d: Cannot call method getAuthPassword on possibly null value
PossiblyNullReference on line %d: Cannot call method getAuthIdentifierName on possibly null value
