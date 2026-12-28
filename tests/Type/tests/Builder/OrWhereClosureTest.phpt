--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** @param Builder<Customer> $query */
function test_nested(Builder $query, Vehicle $vehicle): void
{
    $query->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Customer> */
        $q->whereNull('id');
    });
    $query->orWhere(function (Builder $q): void {
        /** @psalm-check-type-exact $q = Builder<Customer> */
        $q->whereNull('id');
    });
    Customer::orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Customer&static> */
        $q->whereNull('id');
    });
    $vehicle->customer()->orWhere(function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Customer> */
        $q->whereNull('id');
    });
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
}

function select_id(QueryBuilder $query): void
{
    $query->select('id');
}

/**
 * The closure of a subquery takes the base query builder, so it must not get the type of a nested where.
 *
 * @param Builder<Customer> $query
 * @param list<string> $rest
 */
function test_subquery(Builder $query, ?string $operator, array $rest): void
{
    $subquery = fn(QueryBuilder $q): QueryBuilder => $q->select('id');
    $query->orWhere($subquery, 'Pro');
    $query->orWhere(fn(QueryBuilder $q): QueryBuilder => $q->select('id'), 'Pro');
    $query->orWhere(fn(QueryBuilder $q): QueryBuilder => $q->select('id'), null);
    $query->orWhere(fn(QueryBuilder $q): QueryBuilder => $q->select('id'), '=', 'Pro');
    $query->orWhere(fn(QueryBuilder $q): QueryBuilder => $q->select('id'), $operator, 'Pro');
    $query->orWhere(fn(QueryBuilder $q): QueryBuilder => $q->select('id'), ...$rest);
    $query->orWhere(function (QueryBuilder ...$qs): void {
        select_id($qs[0]);
    }, 'Pro');
}
?>
--EXPECTF--
