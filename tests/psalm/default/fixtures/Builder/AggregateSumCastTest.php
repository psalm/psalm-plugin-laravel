<?php // (int) and is_int() on the query sum of an int column are not redundant: MySQL returns a numeric string

// Without strict_types PHP converts that string for an int parameter or return type, so all of this is correct on MySQL.

namespace App\Sandbox\AggregateSumCast;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2764
 *
 * @return list<int>
 */
function casts_of_query_sums(Vehicle $vehicle, bool $condition): array
{
    $sum = Customer::query()->where('active', true)->sum('vehicles_count');
    $sum_or_zero = $condition ? $sum : 0;

    return [
        (int) Customer::sum('vehicles_count'),
        (int) Customer::query()->sum('vehicles_count'),
        (int) $vehicle->customer()->sum('vehicles_count'),
        (int) $sum,
        (int) $sum_or_zero,
        is_int($sum) ? $sum : (int) $sum,
    ];
}

/**
 * The sum is still an int for arithmetic and int parameters.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1004
 *
 * @return list<int|float>
 */
function query_sums_without_a_cast(Vehicle $vehicle): array
{
    $sum = Customer::query()->sum('vehicles_count');

    return [
        $sum + $vehicle->customer()->sum('vehicles_count'),
        $sum / 1000,
        intdiv($sum, 1000),
    ];
}

function returned_query_sum(): int
{
    return Customer::sum('vehicles_count');
}

/**
 * A collection adds the values in PHP, so there the cast is redundant.
 *
 * @param Collection<int, Customer> $support
 * @param EloquentCollection<int, Customer> $eloquent
 *
 * @return list<int>
 */
function casts_of_collection_sums(Collection $support, EloquentCollection $eloquent): array
{
    return [
        (int) $support->sum('vehicles_count'), // error: RedundantCast
        (int) $eloquent->sum('vehicles_count'), // error: RedundantCast
    ];
}
