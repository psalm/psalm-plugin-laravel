--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;

// The condition and the `user()` call must name the same guard.
function _ternary(): ?string
{
    $_same = auth('web')->check() ? auth('web')->user() : null;
    /** @psalm-check-type-exact $_same = User|null */

    $_in = auth('web')->check() ? auth('web')->user() : 'guest';
    /** @psalm-check-type-exact $_in = User|'guest' */

    $_other = auth('web')->check() ? auth('admin')->user() : 'guest';
    /** @psalm-check-type-exact $_other = User|'guest'|null */

    $_else = auth('web')->check() ? 'in' : auth('web')->user();
    /** @psalm-check-type-exact $_else = 'in'|User|null */

    $_guest = auth('web')->guest() ? 'out' : auth('web')->user();
    /** @psalm-check-type-exact $_guest = User|'out' */

    return null;
}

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

    if (auth('admin')->check()) {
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
        $_else = auth('web')->user();
        /** @psalm-check-type-exact $_else = User */
        $_viaGuard = auth()->guard('web')->user();
        /** @psalm-check-type-exact $_viaGuard = User */
    }
}

function _elseif(): void
{
    if (auth('admin')->guest()) {
        $_a = auth('admin')->user();
        /** @psalm-check-type-exact $_a = User|null */
    } elseif (auth('web')->check()) {
        $_b = [auth('admin')->user(), auth('web')->user()];
        /** @psalm-check-type-exact $_b = list{User, User} */
    } else {
        $_c = [auth('admin')->user(), auth('web')->user()];
        /** @psalm-check-type-exact $_c = list{User, User|null} */
    }
}

function _booleanOperators(): void
{
    $_and = auth('web')->check() && auth('web')->user()->getAuthIdentifierName() !== '';
    /** @psalm-check-type-exact $_and = bool */

    $_or = auth('web')->guest() || auth('web')->user()->getAuthIdentifierName() === '';
    /** @psalm-check-type-exact $_or = bool */
}

/** A default-guard `check()` narrows the default guard's `user()` (`web` in the type-test app), not another guard's. */
function _defaultGuard(): void
{
    if (auth()->check()) {
        $_default = auth()->user();
        /** @psalm-check-type-exact $_default = User */
        $_facade = Auth::user();
        /** @psalm-check-type-exact $_facade = User */
        $_admin = auth('admin')->user();
        /** @psalm-check-type-exact $_admin = User|null */
    }

    if (Auth::guest()) {
        $_guest = auth()->user();
        /** @psalm-check-type-exact $_guest = User|null */
    } else {
        $_else = auth()->user();
        /** @psalm-check-type-exact $_else = User */
    }
}

/** What the condition proved does not outlive a login, a logout, or a function boundary. */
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
        $_closure = static fn(): ?User => auth('web')->user();
        /** @psalm-check-type-exact $_closure = Closure[impure]():(User|null) */
    }
}

--EXPECTF--
