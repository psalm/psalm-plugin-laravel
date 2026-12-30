<?php // the query sum of an int column is never a string for Psalm, although MySQL returns a numeric string

declare(strict_types=1);

namespace App\Sandbox\AggregateSumKnownLimitation;

use App\Models\Customer;

/**
 * @see \Psalm\LaravelPlugin\Handlers\Eloquent\BuilderAggregateHandler::narrowSum()
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2764
 */
function is_string_of_query_sum(): int
{
    $sum = Customer::sum('vehicles_count');

    return is_string($sum) ? (int) $sum : $sum; // error: TypeDoesNotContainType, RedundantCondition
}

/** Where is_int() is false, the value is a string, but Psalm sees a float. */
function query_sum_or_string(bool $condition): string // error: InvalidReturnType "float"
{
    $sum = $condition ? Customer::sum('vehicles_count') : '0';

    return is_int($sum) ? (string) $sum : $sum; // error: InvalidReturnStatement "float"
}
