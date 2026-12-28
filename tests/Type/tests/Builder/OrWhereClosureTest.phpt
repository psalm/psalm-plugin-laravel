--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\DocblockBuilderChild;
use App\Models\InheritedBuilderModel;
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

/**
 * The handler declines: a parameter narrowed to the Eloquent builder would leave no type for the other branch.
 *
 * @param Builder<Customer> $query
 * @param list<string> $rest
 */
function test_declined_calls(Builder $query, ?string $operator, array $rest): void
{
    $query->orWhere(fn(Builder|QueryBuilder $q): Builder|QueryBuilder => $q instanceof Builder ? $q : $q->select('id'), null);
    $query->orWhere(fn(Builder|QueryBuilder $q): Builder|QueryBuilder => $q instanceof Builder ? $q : $q->select('id'), $operator, 'Pro');
    $query->orWhere(fn(Builder|QueryBuilder $q): Builder|QueryBuilder => $q instanceof Builder ? $q : $q->select('id'), null, ...$rest);
    $query->orWhere(fn(Builder|QueryBuilder ...$qs): Builder|QueryBuilder => $qs[0] instanceof Builder ? $qs[0] : $qs[0]->select('id'));
}

/** @param Builder<Customer>|Builder<Vehicle> $union */
function test_declined_receivers(Builder $union, Customer $customer): void
{
    $union->orWhere(fn(Builder|QueryBuilder $q): Builder|QueryBuilder => $q instanceof Builder ? $q : $q->select('id'));
    $customer->orWhere(fn(Builder|QueryBuilder $q): Builder|QueryBuilder => $q instanceof Builder ? $q : $q->select('id'));
    DocblockBuilderChild::query()->orWhere(fn(Builder|QueryBuilder $q): Builder|QueryBuilder => $q instanceof Builder ? $q : $q->select('id'));
    InheritedBuilderModel::whereNot(function ($static): void {
        $static->orWhere(fn(Builder|QueryBuilder $q): Builder|QueryBuilder => $q instanceof Builder ? $q : $q->select('id'));
    });
}
?>
--EXPECTF--
