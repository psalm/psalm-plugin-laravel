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
                                                        

$_guardApi = Auth::guard(Guards::Api); \Psalm\Testing\assertType('SessionGuard', $_guardWeb);
                                                      

function _diAuthManagerEnum(AuthManager $authManager): void
{
    $_amGuardWeb = $authManager->guard(Guards::Web);
                                                              

    $_amUser = $authManager->guard(Guards::Web)->user(); \Psalm\Testing\assertType('SessionGuard', $_amGuardWeb);
                                                        \Psalm\Testing\assertType('User|null', $_amUser);
} \Psalm\Testing\assertType('TokenGuard', $_guardApi);

// Int-backed enums are out of scope — decline and fall back to the stub's declared union.
$_guardIntEnum = Auth::guard(IntGuards::Web);
                                                                   

// Pure (non-backed) enums are out of scope — decline and fall back to the stub's declared union.
$_guardPureEnum = Auth::guard(PureGuards::Web); \Psalm\Testing\assertType('Guard|StatefulGuard', $_guardIntEnum);
                                                                    

// A plain class constant on a string-backed enum is a ClassConstFetch too, but its name
// isn't a case — must decline (not crash) and fall back to the stub's declared union.
$_guardClassConstant = Auth::guard(GuardsWithConstant::DEFAULT); \Psalm\Testing\assertType('Guard|StatefulGuard', $_guardPureEnum);
                                                                          \Psalm\Testing\assertType('Guard|StatefulGuard', $_guardClassConstant);
?>
