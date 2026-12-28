--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** @param Builder<Customer> $query */
function test_nested(Builder $query, ?string $operator): void
{
    $query->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Customer> */
        $q->whereNull('id');
    });
    $query->orWhere(function (Builder $q): void {
        /** @psalm-check-type-exact $q = Builder<Customer> */
        $q->whereNull('id');
    });
    // Three parameters at run time, so the operator is null and not the value.
    Vehicle::query()->orWhere(column: function ($q): void {
        /** @psalm-check-type-exact $q = App\Builders\VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }, value: 'Pro');
    // The operator may be null, so both builders are possible.
    $query->orWhere(function (QueryBuilder $q): void {
        $q->select('id');
    }, $operator, 'Pro');
}

/**
 * @template T of Model
 * @param Builder<T> $query
 */
function test_generic(Builder $query): void
{
    $query->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<T> */
        $q->whereNull('id');
    });
    $query->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = QueryBuilder */
        $q->select('id');
    }, 'Pro');
}

/** @param Builder<Customer> $query */
function test_subquery(Builder $query, Customer $customer, ?string $value): void
{
    $query->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = QueryBuilder */
        $q->select('id');
    }, $value);
    $query->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = QueryBuilder */
        $q->select('id');
    }, null);
    $query->where(function (QueryBuilder $q): void {
        $q->select('id');
    }, '=', 'Pro');
    Vehicle::orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = QueryBuilder */
        $q->select('type');
    }, '=', 'Pro');
    $customer->vehicles()->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = QueryBuilder */
        $q->select('type');
    }, 'Pro');
}

/** @param Builder<Customer> $query */
function test_closure_in_a_variable(Builder $query, \Closure $closure): void
{
    $typed = function (QueryBuilder $q): void {
        $q->select('id');
    };
    $query->orWhere($typed, 'Pro');
    $query->orWhere($closure);
}
?>
--EXPECTF--
