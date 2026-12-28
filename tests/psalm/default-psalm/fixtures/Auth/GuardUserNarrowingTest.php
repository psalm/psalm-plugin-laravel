<?php declare(strict_types=1);

namespace App;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use function Psalm\Testing\assertType;

function _if(): void
{
    if (auth('web')->check()) {
        $_then = auth('web')->user();
        assertType('User', $_then);
    } else {
        $_else = auth('web')->user();
        assertType('User|null', $_else);
    }

    $_after = auth('web')->user();
    assertType('User|null', $_after);

    if (auth('web')->guest()) {
        $_guest = auth('web')->user();
        assertType('User|null', $_guest);
    } else {
        $_authenticated = auth('web')->user();
        assertType('User', $_authenticated);
    }

    if (!auth('web')->check()) {
        $_negated = auth('web')->user();
        assertType('User|null', $_negated);
    } else {
        $_negatedElse = auth('web')->user();
        assertType('User', $_negatedElse);
    }

    if (auth('api')->check()) {
        $_otherGuard = auth('web')->user();
        assertType('User|null', $_otherGuard);
    }
}

/** The Blade compilation of `@auth('web')` / `@guest('web') ... @else`. */
function _compiledBlade(): void
{
    if (auth()->guard('web')->check()) {
        $_auth = auth('web')->user();
        assertType('User', $_auth);
    }

    if (auth()->guard('web')->guest()) {
        $_guest = auth('web')->user();
        assertType('User|null', $_guest);
    } else {
        $_viaGuard = auth()->guard('web')->user();
        assertType('User', $_viaGuard);
        $_viaFacade = Auth::guard('web')->user();
        assertType('User', $_viaFacade);
    }
}

/** Each later branch runs only when every earlier condition was false, the `elseif` condition included. */
function _elseif(): void
{
    if (auth('api')->guest()) {
        $_a = auth('api')->user();
        assertType('User|null', $_a);
    } elseif (auth('api')->user()->getAuthIdentifierName() !== '' && auth('web')->check()) {
        $_b = [auth('api')->user(), auth('web')->user()];
        assertType('list{User, User}', $_b);
    } else {
        $_c = [auth('api')->user(), auth('web')->user()];
        assertType('list{User, User|null}', $_c);
    }
}

/** The default form matches the default form only: the default guard can be switched at runtime. */
function _defaultGuard(): void
{
    if (auth()->check()) {
        $_helper = auth()->user();
        assertType('User', $_helper);
        $_facade = Auth::user();
        assertType('User', $_facade);
        $_guard = auth()->guard()->user();
        assertType('User', $_guard);
        $_named = auth('web')->user();
        assertType('User|null', $_named);
    }

    if (Auth::guest()) {
        $_guest = auth()->user();
        assertType('User|null', $_guest);
    } else {
        $_else = auth()->user();
        assertType('User', $_else);
    }

    if (auth('web')->check()) {
        $_default = auth()->user();
        assertType('User|null', $_default);
    }
}

/** Each branch or right operand runs only on one outcome of the condition before it. */
function _ternary(): void
{
    $_check = auth('web')->check() ? auth('web')->user() : 'guest';
    assertType('User|\'guest\'', $_check);
    $_checkElse = auth('web')->check() ? 'user' : auth('web')->user();
    assertType('User|\'user\'|null', $_checkElse);
    $_guest = auth('web')->guest() ? 'guest' : auth('web')->user();
    assertType('User|\'guest\'', $_guest);
    $_short = auth('web')->guest() ?: auth('web')->user();
    assertType('User|true', $_short);
    $_default = Auth::check() ? auth()->user() : 'guest';
    assertType('User|\'guest\'', $_default);
    $_nested = auth('web')->check() ? (auth('api')->guest() ? 'guest' : [auth('web')->user(), auth('api')->user()]) : 'guest';
    assertType('\'guest\'|list{User, User}', $_nested);
    $_otherGuard = auth('api')->check() ? auth('web')->user() : 'guest';
    assertType('User|\'guest\'|null', $_otherGuard);
    $_afterLogout = auth('web')->check() && $_check !== 'guest' ? [auth('web')->logout(), auth('web')->user()] : 'guest';
    assertType('\'guest\'|list{void, User|null}', $_afterLogout);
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
        auth('web')->check() || auth('web')->user()->getAuthPassword() === '', // error: PossiblyNullReference "Cannot call method getAuthPassword on possibly null value"
        auth('web')->guest() && auth('web')->user()->getAuthPassword() === '', // error: PossiblyNullReference "Cannot call method getAuthPassword on possibly null value"
        ($flag || auth('web')->check()) && auth('web')->user()->getAuthPassword() === '', // error: PossiblyNullReference "Cannot call method getAuthPassword on possibly null value"
        auth('api')->check() && auth('web')->user()->getAuthPassword() === '', // error: PossiblyNullReference "Cannot call method getAuthPassword on possibly null value"
        auth('web')->check() && auth('web')->loginUsingId(1) !== false && auth('web')->user()->getAuthPassword() === '', // error: PossiblyNullReference "Cannot call method getAuthPassword on possibly null value"
        auth('web')->guest() || (new Session())->logout() || auth('web')->user()->getAuthPassword() === '', // error: PossiblyNullReference "Cannot call method getAuthPassword on possibly null value"
        auth()->check() && (new Session())->shouldUse('api') && auth()->user()->getAuthPassword() === '', // error: PossiblyNullReference "Cannot call method getAuthPassword on possibly null value"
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
        assertType('User|null', $_flag);
    }

    if (auth('web')->check() && $session->logout()) {
        $_loggedOutInCondition = auth('web')->user();
        assertType('User|null', $_loggedOutInCondition);
    }
}

/** What the condition proved does not outlive a login, a logout, a guard switch, a loop iteration or a function boundary. */
function _invalidated(): void
{
    if (auth('web')->check()) {
        auth('web')->logout();
        $_afterLogout = auth('web')->user();
        assertType('User|null', $_afterLogout);
    }

    if (auth('web')->check()) {
        $_before = auth('web')->user();
        assertType('User', $_before);
        auth('web')->setUser(new User());
        $_afterSetUser = auth('web')->user();
        assertType('User|null', $_afterSetUser);
    }

    if (auth('web')->check()) {
        auth()->forgetGuards();
        $_afterForgetGuards = auth('web')->user();
        assertType('User|null', $_afterForgetGuards);
    }

    $_ternaryForgetGuards = auth('web')->check() ? [auth()->forgetGuards(), auth('web')->user()][1] : 'guest';
    assertType('User|\'guest\'|null', $_ternaryForgetGuards);

    if (auth()->check()) {
        Auth::shouldUse('api');
        $_afterSwitch = auth()->user();
        assertType('User|null', $_afterSwitch);
    }

    if (auth('web')->check()) {
        // read before login() runs, so it is still proven
        auth('web')->login(auth('web')->user());
    }

    if (auth('web')->check()) {
        foreach ([1, 2] as $_i) {
            $_inLoop = auth('web')->user();
            assertType('User|null', $_inLoop);
            auth('web')->logout();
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
        assertType('User|null', $_afterInvokedClosure);
    }
}

?>
