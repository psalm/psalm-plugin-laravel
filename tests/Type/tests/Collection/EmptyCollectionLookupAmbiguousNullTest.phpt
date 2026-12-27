--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
// https://github.com/laravel/framework/pull/63171 widens $value to mixed. Drop this test and the handler's
// isAmbiguousWithPopulatedReceiver() guard once the lowest supported Laravel has it.
$doc = (string) (new \ReflectionMethod(\Illuminate\Support\Collection::class, 'containsStrict'))->getDocComment();
if (preg_match('/@param\s+TValue\s*\|\s*null\s+\$value\b/', $doc) !== 1) {
    echo 'skip Collection::containsStrict() no longer types $value as TValue|null';
}
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;

/**
 * `TValue|null` quotes `null` for TValue = never and for TValue = null alike, so the quoted type cannot
 * prove this receiver is empty.
 *
 * @param Collection<int, null> $nulls
 */
function value_template_absorbed_by_null(Collection $nulls): bool
{
    return $nulls->containsStrict('name', 1);
}
?>
--EXPECTF--
InvalidArgument on line %d: Argument 2 of Illuminate\Support\Collection::containsStrict expects null, but 1 provided
