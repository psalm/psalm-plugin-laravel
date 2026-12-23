<?php declare(strict_types=1);

/**
 * Carbon's `CarbonInterface::isoWeekday()` is dual-purpose:
 *   - `null` (default) returns the ISO weekday (1=Monday..7=Sunday).
 *   - any other value returns a new `static` instance set to that weekday.
 *
 * The stubs under `stubs/integrations/carbon/` narrow the getters (`int<1, 7>`, `int<0, 6>`) and
 * keep the setters `static` on every supported Carbon version (the setter used to collapse to the
 * getter branch, #1059; `tz('UTC')` is the case that mattered on Carbon 3.10 and 3.11).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/922
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1059
 */

use Carbon\Carbon;
use Carbon\WeekDay;

$_dow = Carbon::now()->isoWeekday();
                                                

$_mondayInt = Carbon::now()->isoWeekday(1); \Psalm\Testing\assertType('int<1, 7>', $_dow);
                                                           

$_mondayEnum = Carbon::now()->isoWeekday(WeekDay::Monday); \Psalm\Testing\assertType('\\Carbon\\Carbon', $_mondayInt);
                                                            

$_weekday = Carbon::now()->weekday(); \Psalm\Testing\assertType('\\Carbon\\Carbon', $_mondayEnum);
                                                    

$_zone = Carbon::now()->tz(); \Psalm\Testing\assertType('int<0, 6>', $_weekday);
                                              

$_utc = Carbon::now()->tz('UTC'); \Psalm\Testing\assertType('string', $_zone);
                                                      \Psalm\Testing\assertType('\\Carbon\\Carbon', $_utc);
?>
