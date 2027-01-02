<?php
// psalm-tester: requires laravel/framework >=13.5.0
declare(strict_types=1);

namespace App;

use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Auth\TokenGuard;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use function Psalm\Testing\assertType;

enum Guards: string
{
    case Web = 'web';
    case Api = 'api';
}

enum IntGuards: int
{
    case Web = 1;
}

enum PureGuards
{
    case Web;
}

enum GuardsWithConstant: string
{
    public const DEFAULT = 'web';

    case Web = 'web';
}

// String-backed enum case resolves the guard name exactly like the literal string does.
$_guardWeb = Auth::guard(Guards::Web);

$_guardApi = Auth::guard(Guards::Api);
assertType('SessionGuard', $_guardWeb);

function _diAuthManagerEnum(AuthManager $authManager): void
{
    $_amGuardWeb = $authManager->guard(Guards::Web);

    $_amUser = $authManager->guard(Guards::Web)->user();
    assertType('SessionGuard', $_amGuardWeb);
    assertType('User|null', $_amUser);
}
assertType('TokenGuard', $_guardApi);

// Int-backed enums are out of scope — decline and fall back to the stub's declared union.
$_guardIntEnum = Auth::guard(IntGuards::Web);

// Pure (non-backed) enums are out of scope — decline and fall back to the stub's declared union.
$_guardPureEnum = Auth::guard(PureGuards::Web);
assertType('Guard|StatefulGuard', $_guardIntEnum);

// A plain class constant on a string-backed enum is a ClassConstFetch too, but its name
// isn't a case — must decline (not crash) and fall back to the stub's declared union.
$_guardClassConstant = Auth::guard(GuardsWithConstant::DEFAULT);
assertType('Guard|StatefulGuard', $_guardPureEnum);
assertType('Guard|StatefulGuard', $_guardClassConstant);

// The `auth()` helper resolves enum cases like `Auth::guard()` does.
auth(Guards::Web)->logout();
assertType('TokenGuard', auth(Guards::Api));
assertType('Guard|StatefulGuard', auth(IntGuards::Web));
assertType('Guard|StatefulGuard', auth(PureGuards::Web));
?>
