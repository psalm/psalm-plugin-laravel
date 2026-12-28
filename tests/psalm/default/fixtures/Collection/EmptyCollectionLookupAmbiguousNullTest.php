<?php
// psalm-tester: requires laravel/framework <13.50.0
// https://github.com/laravel/framework/pull/63171 widens $value to mixed in 13.50. Drop this test and the handler's
// isAmbiguousWithPopulatedReceiver() guard once the lowest supported Laravel has it.
declare(strict_types=1);

use Illuminate\Support\Collection;

/**
 * `TValue|null` quotes `null` for TValue = never and for TValue = null alike, so the quoted type cannot
 * prove this receiver is empty.
 *
 * @param Collection<int, null> $nulls
 */
function value_template_absorbed_by_null(Collection $nulls): bool
{
    return $nulls->containsStrict('name', 1); // error: InvalidArgument "Argument 2 of Illuminate\Support\Collection::containsStrict expects null, but 1 provided"
}
?>
