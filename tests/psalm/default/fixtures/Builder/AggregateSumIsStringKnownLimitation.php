<?php // is_string() on the query sum of an int column is reported, although MySQL returns a numeric string

declare(strict_types=1);

namespace App\Sandbox\AggregateSumIsString;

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
