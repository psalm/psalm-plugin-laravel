--FILE--
<?php declare(strict_types=1);

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The app that uses a package chooses the user model, so the user stays at Laravel's declared types. */
function package_user(Guard $guard, Request $request): void
{
    $_facade = Auth::user();
    /** @psalm-check-type-exact $_facade = Authenticatable|null */

    $_helper = auth()->user();
    /** @psalm-check-type-exact $_helper = Authenticatable|null */

    $_guard = $guard->user();
    /** @psalm-check-type-exact $_guard = Authenticatable|null */

    $_namedGuard = auth('web')->user();
    /** @psalm-check-type-exact $_namedGuard = Authenticatable|null */

    $_request = $request->user();
    /** @psalm-check-type-exact $_request = mixed */
}

/** Reached through `AuthManager::__call()` only, so an unanswered call would be an UndefinedMagicMethod. */
function package_magic_user(): void
{
    $_authenticate = auth()->authenticate();
    /** @psalm-check-type-exact $_authenticate = Authenticatable */

    $_getUser = auth()->getUser();
    /** @psalm-check-type-exact $_getUser = Authenticatable|null */
}

function package_authenticated_user(): void
{
    if (auth()->check()) {
        $_default = auth()->user();
        /** @psalm-check-type-exact $_default = Authenticatable */
    }

    if (auth('web')->check()) {
        $_named = auth('web')->user();
        /** @psalm-check-type-exact $_named = Authenticatable */
    }
}

function package_guard(): void
{
    $_web = auth('web');
    /** @psalm-check-type-exact $_web = SessionGuard */

    auth('web')->logout();
}
?>
--EXPECTF--
