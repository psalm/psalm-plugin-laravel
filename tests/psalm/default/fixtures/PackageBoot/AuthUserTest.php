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
                                                                  

    $_helper = auth()->user(); \Psalm\Testing\assertType('Authenticatable|null', $_facade);
                                                                  

    $_guard = $guard->user(); \Psalm\Testing\assertType('Authenticatable|null', $_helper);
                                                                 

    $_namedGuard = auth('web')->user(); \Psalm\Testing\assertType('Authenticatable|null', $_guard);
                                                                      

    $_request = $request->user(); \Psalm\Testing\assertType('Authenticatable|null', $_namedGuard);
                                                     \Psalm\Testing\assertType('mixed', $_request);
}

/** Reached through `AuthManager::__call()` only, so an unanswered call would be an UndefinedMagicMethod. */
function package_magic_user(): void
{
    $_authenticate = auth()->authenticate();
                                                                   

    $_getUser = auth()->getUser(); \Psalm\Testing\assertType('Authenticatable', $_authenticate);
                                                                    \Psalm\Testing\assertType('Authenticatable|null', $_getUser);
}

function package_authenticated_user(): void
{
    if (auth()->check()) {
        $_default = auth()->user();
                                                                   \Psalm\Testing\assertType('Authenticatable', $_default);
    }

    if (auth('web')->check()) {
        $_named = auth('web')->user();
                                                                 \Psalm\Testing\assertType('Authenticatable', $_named);
    }
}

function package_guard(): void
{
    $_web = auth('web');
                                                       

    auth('web')->logout(); \Psalm\Testing\assertType('SessionGuard', $_web);
}
?>
