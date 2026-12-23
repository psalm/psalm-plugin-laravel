--FILE--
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

/*
 * The constraint closure of a relation aggregate receives the related model's builder: `Builder::withAggregate()` runs
 * it through `callScope()` on `$relation->getRelated()->newQuery()`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1778
 */

function test_builder_methods(): void
{
    Customer::query()->withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
    Customer::query()->withExists(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
    Customer::query()->withSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    Customer::query()->withMax(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    Customer::query()->withMin(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    Customer::query()->withAvg(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    Customer::query()->withAggregate(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year', 'max');
}

function test_model_methods(Customer $customer): void
{
    $customer->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
    $customer->loadExists(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
    $customer->loadSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customer->loadMax(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customer->loadMin(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customer->loadAvg(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customer->loadAggregate(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year', 'max');
}

/** @param Collection<int, Customer> $customers */
function test_collection_methods(Collection $customers): void
{
    $customers->loadCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
    $customers->loadExists(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
    $customers->loadSum(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customers->loadMax(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customers->loadMin(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customers->loadAvg(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    $customers->loadAggregate(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year', 'max');
}

/** A static call, a Relation and a custom builder reach the same method. */
function test_other_receivers(Customer $customer): void
{
    Customer::withCount(['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
    $customer->vehicles()->withCount(['workOrders' => function ($q): void {
        /** @psalm-check-type-exact $q = WorkOrderBuilder<WorkOrder> */
        $q->whereCompleted();
    }]);
    Vehicle::query()->withCount(['workOrders' => function ($q): void {
        /** @psalm-check-type-exact $q = WorkOrderBuilder<WorkOrder> */
        $q->whereCompleted();
    }]);
}

/** A related model without a custom builder gets the base builder of that model. */
function test_plain_builder(): void
{
    Supplier::query()->withCount(['parts' => function ($q): void {
        /** @psalm-check-type-exact $q = Builder<Part> */
        $q->where('name', 'x');
    }]);
}

/** `relation as alias` names the relation before it; the entries beside the closure do not disturb it. */
function test_alias_and_sibling_entries(): void
{
    Customer::query()->withSum(['vehicles AS year_total' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }], 'year');
    Customer::query()->withCount(['vehicles', 'workOrders', 'vehicles as electric_count' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
    }]);
}

function test_named_arguments(): void
{
    Customer::query()->withSum(column: 'year', relation: ['vehicles' => function ($q): void {
        /** @psalm-check-type-exact $q = VehicleBuilder<Vehicle> */
        $q->whereElectric();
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
    Customer::query()->withCount(['vehicles' => function (Relation $q): void {
        $q->where('year', 2020);
    }]);
}
?>
--EXPECTF--
InvalidArgument on line %d: Argument 1 of Illuminate\Database\Eloquent\Builder::withCount expects array{vehicles?: Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, ...<array-key, mixed>}, but array{vehicles: Closure[%s](Illuminate\Database\Eloquent\Relations\Relation):void} provided
  offset 'vehicles' expects Closure[impure](App\Builders\VehicleBuilder<App\Models\Vehicle>):mixed, Closure[%s](Illuminate\Database\Eloquent\Relations\Relation):void provided
