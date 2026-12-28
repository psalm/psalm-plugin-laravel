<?php declare(strict_types=1);

use App\Builders\VehicleBuilder;
use App\Builders\WorkOrderBuilder;
use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use function Psalm\Testing\assertType;

/**
 * The related model is not proven (a non-literal relation name), so the stub types the callback: an untyped `$q` is
 * `Builder<Model>` and a declared type is accepted as written. `Customer` runs on the base Builder, `Vehicle` on a
 * custom one.
 */

function test_untyped_param_on_the_base_builder(string $relation): void
{
    Customer::query()->whereHas($relation, function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>', $q);
    });
    Customer::query()->has($relation, '>=', 1, 'and', function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>', $q);
    });
    Customer::query()->whereRelation($relation, function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>', $q);
    });
    Customer::query()->whereHasMorph($relation, '*', function ($q, $type): void {
        $q->where('type', $type);
        assertType('Builder<Model>', $q);
        assertType('class-string<Model>', $type);
    });
    Customer::query()->withWhereHas($relation, function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>|Relation<Model, Model, mixed>', $q);
    });
    Customer::query()->withWhereRelation($relation, function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>|Relation<Model, Model, mixed>', $q);
    });
}

function test_untyped_param_on_a_custom_builder(string $relation): void
{
    Vehicle::query()->whereHas($relation, function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>', $q);
    });
    Vehicle::query()->whereRelation($relation, function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>', $q);
    });
    Vehicle::query()->whereHasMorph($relation, '*', function ($q, $type): void {
        $q->where('type', $type);
        assertType('Builder<Model>', $q);
        assertType('class-string<Model>', $type);
    });
    Vehicle::query()->withWhereRelation($relation, function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Model>|Relation<Model, Model, mixed>', $q);
    });
}

/** A Relation object names the related model without the handler. */
function test_relation_object_binds_the_model(Customer $customer): void
{
    Customer::query()->whereHas($customer->vehicles(), function ($q): void {
        $q->where('id', 1);
        assertType('Builder<Vehicle>', $q);
        $q->whereElectric();
    });
}

/** Scopes, custom-builder methods and SoftDeletes macros of the real related model are not undefined. */
function test_methods_of_the_real_model_are_not_reported(string $relation): void
{
    Customer::query()->whereHas($relation, function ($q): void {
        $q->someScope(1);
        $q->whereElectric();
        $q->withTrashed();
    });
    Vehicle::query()->withWhereRelation($relation, function ($q): void {
        $q->someScope(1);
        $q->withTrashed();
    });
}

function test_declared_param_is_accepted_on_the_base_builder(string $relation): void
{
    Customer::query()->whereHas($relation, fn (VehicleBuilder $q): VehicleBuilder => $q->whereElectric());
    Customer::query()->whereHas($relation, fn (Builder $q): Builder => $q->where('id', 1));
    Customer::query()->whereRelation($relation, fn (VehicleBuilder $q): VehicleBuilder => $q->whereElectric());
    Customer::query()->whereDoesntHaveRelation($relation, fn (VehicleBuilder $q): VehicleBuilder => $q->whereElectric());
    Customer::query()->whereMorphRelation($relation, '*', fn (VehicleBuilder $q): VehicleBuilder => $q->whereElectric());
    Customer::query()->whereHasMorph($relation, '*', fn (VehicleBuilder $q, string $type): Builder => $q->where('type', $type));
    Customer::query()->withWhereHas($relation, fn (VehicleBuilder|HasMany $q) => $q->where('id', 1));
    Customer::query()->withWhereRelation($relation, fn (VehicleBuilder|HasMany $q) => $q->where('id', 1));
}

function test_declared_param_is_accepted_on_a_custom_builder(string $relation): void
{
    Vehicle::query()->whereHas($relation, fn (WorkOrderBuilder $q): WorkOrderBuilder => $q->whereCompleted());
    Vehicle::query()->whereHas($relation, fn (Builder $q): Builder => $q->where('id', 1));
    Vehicle::query()->whereRelation($relation, fn (WorkOrderBuilder $q): WorkOrderBuilder => $q->whereCompleted());
    Vehicle::query()->whereHasMorph($relation, '*', fn (WorkOrderBuilder $q, string $type): Builder => $q->where('type', $type));
    Vehicle::query()->withWhereHas($relation, fn (WorkOrderBuilder|HasMany $q) => $q->where('id', 1));
}

function test_passed_through_callable_is_accepted(string $relation, \Closure $callback): void
{
    $typed = static fn (VehicleBuilder $q): VehicleBuilder => $q->whereElectric();
    Customer::query()->whereHas($relation, $typed);
    Vehicle::query()->whereHas($relation, $typed);
    Customer::query()->whereHas($relation, $callback);
}
?>
