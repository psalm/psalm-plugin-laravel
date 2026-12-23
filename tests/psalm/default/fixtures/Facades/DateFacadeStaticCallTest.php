<?php declare(strict_types=1);

use Illuminate\Support\Facades\Date;

// Default app keeps Illuminate\Support\Carbon as the date class, so the handler's
// Carbon -> configured-class swap is the identity here. This guards that the handler
// reproduces the facade's `@method` return types exactly (shape + nullability) and
// that synthesising params for the pseudo `@method` calls does not regress arg checks.
// The configured-class swap itself (e.g. CarbonImmutable) is covered by the unit test,
// since the handler reads the booted app's configured class, not the analysed code.

// Non-null date methods.
$_now = Date::now();
                                                                 

$_today = Date::today(); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_now);
                                                                   

$_parse = Date::parse('2024-01-01'); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_today);
                                                                   

// Call with scalar args — exercises checkMethodArgs against the synthesised params.
$_create = Date::create(2024, 1, 1); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_parse);
                                                                         

// Call with an object arg.
$_instance = Date::instance(new \DateTime()); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon|null', $_create);
                                                                      

// Nullable factory methods — the `|null` must survive the swap.
$_make = Date::make('2024-01-01'); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon', $_instance);
                                                                       

$_testNow = Date::getTestNow(); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon|null', $_make);
                                                                          

// Defer path: methods whose `@method` return type has no Carbon atomic are left to
// Psalm's own `@method` resolution (the handler returns null from both providers).
$_locale = Date::getLocale(); \Psalm\Testing\assertType('\\Illuminate\\Support\\Carbon|null', $_testNow);
                                                

// Defer path with args — guards that the params provider also defers for a method the
// handler does not retype, so arg checking still flows through Psalm's `@method` path.
$_hasFormat = Date::hasFormat('2024-01-01', 'Y-m-d'); \Psalm\Testing\assertType('string', $_locale);
                                                  \Psalm\Testing\assertType('bool', $_hasFormat);
?>
