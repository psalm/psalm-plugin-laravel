<?php declare(strict_types=1);

use App\Builders\VehicleBuilder;
use App\Builders\WorkOrderBuilder;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use function Psalm\Testing\assertType;

/*
 * The constraint closure of a relation aggregate receives the related model's builder: `Builder::withAggregate()` runs
 * it through `callScope()` on `$relation->getRelated()->newQuery()`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1778
 */

function test_builder_methods(): void
{
    Customer::query()->withCount(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
    Customer::query()->withExists(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
    Customer::query()->withSum(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    Customer::query()->withMax(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    Customer::query()->withMin(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    Customer::query()->withAvg(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    Customer::query()->withAggregate(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year', 'max');
}

function test_model_methods(Customer $customer): void
{
    $customer->loadCount(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
    $customer->loadExists(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
    $customer->loadSum(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customer->loadMax(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customer->loadMin(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customer->loadAvg(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customer->loadAggregate(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year', 'max');
}

/** @param Collection<int, Customer> $customers */
function test_collection_methods(Collection $customers): void
{
    $customers->loadCount(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
    $customers->loadExists(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
    $customers->loadSum(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customers->loadMax(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customers->loadMin(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customers->loadAvg(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    $customers->loadAggregate(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year', 'max');
}

/** A static call, a Relation and a custom builder reach the same method. */
function test_other_receivers(Customer $customer): void
{
    Customer::withCount(['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
    $customer->vehicles()->withCount(['workOrders' => function ($q): void {
        $q->whereCompleted();
        assertType('WorkOrderBuilder<WorkOrder>', $q);
    }]);
    Vehicle::query()->withCount(['workOrders' => function ($q): void {
        $q->whereCompleted();
        assertType('WorkOrderBuilder<WorkOrder>', $q);
    }]);
}

/** A related model without a custom builder gets the base builder of that model. */
function test_plain_builder(): void
{
    Supplier::query()->withCount(['parts' => function ($q): void {
        $q->where('name', 'x');
        assertType('Builder<Part>', $q);
    }]);
}

/** `relation as alias` names the relation before it; the entries beside the closure do not disturb it. */
function test_alias_and_sibling_entries(): void
{
    Customer::query()->withSum(['vehicles AS year_total' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }], 'year');
    Customer::query()->withCount(['vehicles', 'workOrders', 'vehicles as electric_count' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
}

function test_named_arguments(): void
{
    Customer::query()->withSum(column: 'year', relation: ['vehicles' => function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }]);
}

/** A declared builder type is accepted, another type is reported like a direct closure argument. */
function test_declared_types(Customer $customer): void
{
    Customer::query()->withCount(['vehicles' => function (Builder $q): void {
        $q->where('year', 2020);
    }]);
    $customer->loadCount(['vehicles' => function (VehicleBuilder $q): void {
        $q->whereElectric();
    }]);
    Customer::query()->withCount(['vehicles' => function (Relation $q): void { // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Builder::withCount expects array{vehicles?: Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, ...<array-key, mixed>}, but array{vehicles: Closure[write-props|read-globals|write-globals|write-refs|io|time](Illuminate\Database\Eloquent\Relations\Relation):void} provided"
        $q->where('year', 2020);
    }]);
    Customer::query()->withCount(['vehicles' => function (Relation $q): void { // error: InvalidArgument "offset 'vehicles' expects Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, Closure[write-props|read-globals|write-globals|write-refs|io|time](Illuminate\Database\Eloquent\Relations\Relation):void provided"
        $q->where('year', 2020);
    }]);
}
?>
