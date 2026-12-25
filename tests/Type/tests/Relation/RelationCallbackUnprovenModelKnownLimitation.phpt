--FILE--
<?php declare(strict_types=1);

use App\Builders\VehicleBuilder;
use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;

/**
 * An untyped `$q` of an unknown related model is a nominal `Builder<Model>`, so code that is correct for the real
 * builder can be reported. Declaring the param avoids it. Accepted in the docblock of `has()` in the Builder stub.
 */

function only_electric(VehicleBuilder $query): void
{
    $query->whereElectric();
}

/** @param Builder<Vehicle> $query */
function only_vehicles(Builder $query): void
{
    $query->where('year', 2020);
}

/** The real builder may be the custom one, but the slot names only its parent class. */
function test_function_requiring_a_custom_builder(string $relation): void
{
    Customer::query()->whereHas($relation, function ($q): void {
        only_electric($q);
    });
    Customer::query()->whereHas($relation, function (VehicleBuilder $q): void {
        only_electric($q);
    });
}

/** The real model may be Vehicle, but the slot names only `Model`. */
function test_function_requiring_a_concrete_model(string $relation): void
{
    Customer::query()->whereHas($relation, function ($q): void {
        only_vehicles($q);
    });
}

/** `scopeWhereLike($query, array $columns, string $value)` on the real model wins at runtime, but the query builder's `whereLike()` checks the arguments. */
function test_local_scope_named_like_a_query_builder_method(string $relation): void
{
    Customer::query()->whereHas($relation, function ($q): void {
        $q->whereLike(['make', 'model'], 'x');
    });
}

/** Not reported: a TypeError at runtime, as the closure also receives the Relation, but the bare `\Closure` accepts any declared param. */
function test_eager_load_builder_only_hint_is_missed(string $relation): void
{
    Customer::query()->withWhereHas($relation, fn (Builder $q): Builder => $q->where('id', 1));
}
?>
--EXPECTF--
ArgumentTypeCoercion on line %d: Argument 1 of only_electric expects App\Builders\VehicleBuilder<Illuminate\Database\Eloquent\Model>, but parent type Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model> provided
ArgumentTypeCoercion on line %d: Argument 1 of only_vehicles expects Illuminate\Database\Eloquent\Builder<App\Models\Vehicle>, but parent type Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model> provided
InvalidArgument on line %d: Argument 1 of Illuminate\Database\Query\Builder::whereLike expects Illuminate\Contracts\Database\Query\Expression|string, but list{'make', 'model'} provided
