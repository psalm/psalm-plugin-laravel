<?php declare(strict_types=1);

$_user = \Illuminate\Support\Facades\Auth::user();
                                                                             

// All facade methods handled by AuthMethodHandler must not crash Psalm 7
// (previously getUser/authenticate/etc. caused UnexpectedValueException
// because getMethodParams returned null for @method-annotated methods)
$_getUser = \Illuminate\Support\Facades\Auth::getUser(); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_user);
                                                                                

$_authenticate = \Illuminate\Support\Facades\Auth::authenticate(); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_getUser);
                                                                                

$_loginUsingId = \Illuminate\Support\Facades\Auth::loginUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User', $_authenticate);
                                                                                      

$_onceUsingId = \Illuminate\Support\Facades\Auth::onceUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_loginUsingId);
                                                                                     

$_getLastAttempted = \Illuminate\Support\Facades\Auth::getLastAttempted(); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_onceUsingId);
                                                                                         

$_logoutOtherDevices = \Illuminate\Support\Facades\Auth::logoutOtherDevices('secret'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_getLastAttempted);
                                                                                           

$_loginUsingIdWithRemember = \Illuminate\Support\Facades\Auth::loginUsingId(1, true); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_logoutOtherDevices);
                                                                                                  

// Auth::guard() return type narrowing
$_guardWeb = \Illuminate\Support\Facades\Auth::guard('web'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_loginUsingIdWithRemember);
                                                                         

$_guardNoArg = \Illuminate\Support\Facades\Auth::guard(); \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_guardWeb);
                                                                           

/** @var string $guardName */
$guardName = 'web'; \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_guardNoArg);
$_guardDynamic = \Illuminate\Support\Facades\Auth::guard($guardName);
// dynamic guard name — falls back to stub's declared union type
                                                                                                                         

$_guardUnknown = \Illuminate\Support\Facades\Auth::guard('nonexistent-guard'); \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Auth\\Guard|\\Illuminate\\Contracts\\Auth\\StatefulGuard', $_guardDynamic);
// unknown guard name — falls back to stub's declared union type
                                                                                                                         

$_guardNull = \Illuminate\Support\Facades\Auth::guard(null); \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Auth\\Guard|\\Illuminate\\Contracts\\Auth\\StatefulGuard', $_guardUnknown);
// null is equivalent to no argument — narrows to the default guard's concrete class
                                                                          

$_guardApi = \Illuminate\Support\Facades\Auth::guard('api'); \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_guardNull);
                                                                       

// DI-injected AuthManager — same narrowing as the facade (see issue #765)
function _diAuthManager(\Illuminate\Auth\AuthManager $authManager): void {
    $_amGuardWeb = $authManager->guard('web');
                                                                               

    $_amGuardApi = $authManager->guard('api'); \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_amGuardWeb);
                                                                             

    $_amGuardNoArg = $authManager->guard(); \Psalm\Testing\assertType('\\Illuminate\\Auth\\TokenGuard', $_amGuardApi);
                                                                                 

    $_amGuardNull = $authManager->guard(null); \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_amGuardNoArg);
    // null is equivalent to no argument — narrows to the default guard's concrete class
                                                                                

    $_amGuardUnknown = $authManager->guard('nonexistent-guard'); \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_amGuardNull);
    // unknown guard name — falls back to the declared union type
                                                                                                                               

    $_amUser = $authManager->user(); \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Auth\\Guard|\\Illuminate\\Contracts\\Auth\\StatefulGuard', $_amGuardUnknown);
                                                                                   

    $_amLoginUsingId = $authManager->loginUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_amUser);
                                                                                            

    $_amOnceUsingId = $authManager->onceUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_amLoginUsingId);
                                                                                           

    // Issue #854: methods reached via AuthManager::__call that are NOT on the @mixin
    // Guard|StatefulGuard interfaces. Without explicit getMethodParams entries Psalm
    // crashed with "Cannot get method params for Illuminate\Auth\AuthManager::<method>".
    $_amAuthenticate = $authManager->authenticate(); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_amOnceUsingId);
                                                                                      

    $_amGetUser = $authManager->getUser(); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User', $_amAuthenticate);
                                                                                      

    $_amGetLastAttempted = $authManager->getLastAttempted(); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_amGetUser);
                                                                                               

    $_amLogoutOtherDevices = $authManager->logoutOtherDevices('secret'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_amGetLastAttempted);
                                                                                                 

    // Chained calls — the acceptance example from issue #765
    $_amChainedUser = $authManager->guard('web')->user(); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_amLogoutOtherDevices);
                                                                                          

    $_amChainedLogin = $authManager->guard('web')->loginUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_amChainedUser);
                                                                                            

    // dynamic guard name — falls back to the declared union type
    /** @var string $dynamic */
    $dynamic = 'web'; \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_amChainedLogin);
    $_amGuardDynamic = $authManager->guard($dynamic);
                                                                                                                                \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Auth\\Guard|\\Illuminate\\Contracts\\Auth\\StatefulGuard', $_amGuardDynamic);
} \Psalm\Testing\assertType('\\Illuminate\\Auth\\TokenGuard', $_guardApi);

// DI-injected by the Factory contract — narrowing applies through the interface too
function _diAuthFactory(\Illuminate\Contracts\Auth\Factory $factory): void {
    $_fGuardWeb = $factory->guard('web');
                                                                              

    $_fGuardApi = $factory->guard('api'); \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_fGuardWeb);
                                                                             \Psalm\Testing\assertType('\\Illuminate\\Auth\\TokenGuard', $_fGuardApi);
}

// Direct concrete-guard DI — GuardHandler registers the concrete classes so that calls
// resolving to the concrete class (not the interface) still receive narrowing.
function _diSessionGuard(\Illuminate\Auth\SessionGuard $guard): void {
    $_sgUser = $guard->user();
                                                                                   

    $_sgLogin = $guard->loginUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_sgUser);
                                                                                     

    $_sgOnce = $guard->onceUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_sgLogin);
                                                                                     \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_sgOnce);
}

function _diTokenGuard(\Illuminate\Auth\TokenGuard $guard): void {
    $_tgUser = $guard->user();
                                                                                    \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_tgUser);
}

function _diRequestGuard(\Illuminate\Auth\RequestGuard $guard): void {
    $_rgUser = $guard->user();
                                                                                    \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_rgUser);
}

// DI-injected by the StatefulGuard contract — covers cases where @mixin routes AuthManager
// methods here, but also direct usage if someone types against the interface.
function _diStatefulGuard(\Illuminate\Contracts\Auth\StatefulGuard $guard): void {
    $_stUser = $guard->user();
                                                                                   

    $_stLogin = $guard->loginUsingId(1); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|null', $_stUser);
                                                                                      \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Auth\\User|false', $_stLogin);
}

// `auth()` helper narrowing — issue #979.
// String-literal guard names resolve to the concrete driver class so calls like
// `auth('web')->logout()` succeed (logout is on StatefulGuard, not the Guard contract).
$_authWeb = auth('web');
                                                                        

// Regression assertion for #979: the original failure was UndefinedInterfaceMethod on
// `auth('web')->logout()`. Once auth('web') narrows to SessionGuard, the call resolves.
auth('web')->logout(); \Psalm\Testing\assertType('\\Illuminate\\Auth\\SessionGuard', $_authWeb);

$_authApi = auth('api');
                                                                      

// No-arg / literal-null preserve the stub's AuthManager return so the manager-only
// methods (extend, provider, guard, …) stay reachable. AuthManager's @mixin StatefulGuard
// still covers `auth()->logout()`.
$_authNoArg = auth(); \Psalm\Testing\assertType('\\Illuminate\\Auth\\TokenGuard', $_authApi);
                                                                         

$_authNullArg = auth(null); \Psalm\Testing\assertType('\\Illuminate\\Auth\\AuthManager', $_authNoArg);
                                                                           

/** @var string $dynamicGuardName */
$dynamicGuardName = 'web'; \Psalm\Testing\assertType('\\Illuminate\\Auth\\AuthManager', $_authNullArg);
$_authDynamic = auth($dynamicGuardName);
// dynamic guard name — falls back to the stub-declared union
                                                                                                                        

$_authUnknown = auth('nonexistent-guard'); \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Auth\\Guard|\\Illuminate\\Contracts\\Auth\\StatefulGuard', $_authDynamic);
// unknown guard name — falls back to the stub-declared union
                                                                                                                         \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Auth\\Guard|\\Illuminate\\Contracts\\Auth\\StatefulGuard', $_authUnknown);
?>
