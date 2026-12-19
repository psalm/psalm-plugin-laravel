--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm-with-optin-custom-issues.xml
--FILE--
<?php declare(strict_types=1);

use App\Collections\WorkOrderCollection;
use App\Models\BaseCollectionCustomer;
use App\Models\Customer;
use App\Models\ForwardingModel;
use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\PseudoMethodModel;
use App\Models\ScopePredicateModel;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Relations registered with `Model::resolveRelationUsing()` (relation-resolver-fixtures.php) are typed like the
 * same relation declared as a method: the closure's body or declared return names the relation, the receiver binds
 * its declaring model. See https://github.com/psalm/psalm-plugin-laravel/issues/2498
 */
function resolver_property(Customer $customer, BaseCollectionCustomer $child, Vehicle $vehicle, Mechanic $mechanic): void
{
    // Same as the declared `vehicles()` relation.
    $_a = $customer->activeVehicles;
    /** @psalm-check-type-exact $_a = Collection<int, Vehicle> */

    $_b = $child->activeVehicles;
    /** @psalm-check-type-exact $_b = Collection<int, Vehicle> */

    $_c = $vehicle->resolvedOwner;
    /** @psalm-check-type-exact $_c = Customer|null */

    $_d = $vehicle->resolvedWorkOrders;
    /** @psalm-check-type-exact $_d = WorkOrderCollection<int, WorkOrder> */

    $_e = $mechanic->resolvedSpecializations;
    /** @psalm-check-type-exact $_e = Collection<int, MechanicSpecialization> */

    $_f = $customer->blockVehicles;
    /** @psalm-check-type-exact $_f = Collection<int, Vehicle> */

    $_g = $customer->modelParamVehicles;
    /** @psalm-check-type-exact $_g = Collection<int, Vehicle> */

    // A final receiver: no subclass registration can shadow its own.
    $_h = $child->sharedVehicles;
    /** @psalm-check-type-exact $_h = WorkOrderCollection<int, WorkOrder> */

    // Registered on Model itself.
    $_i = $vehicle->everyModelVehicles;
    /** @psalm-check-type-exact $_i = Collection<int, Vehicle> */
}

function resolver_method(Customer $customer, BaseCollectionCustomer $child, Vehicle $vehicle, Mechanic $mechanic): void
{
    $_a = $customer->activeVehicles();
    /** @psalm-check-type-exact $_a = HasMany<Vehicle, Customer> */

    $_b = Customer::activeVehicles();
    /** @psalm-check-type-exact $_b = HasMany<Vehicle, Customer> */

    $_c = $child->activeVehicles();
    /** @psalm-check-type-exact $_c = HasMany<Vehicle, BaseCollectionCustomer> */

    $_d = $vehicle->resolvedOwner();
    /** @psalm-check-type-exact $_d = BelongsTo<Customer, Vehicle> */

    $_e = $mechanic->resolvedSpecializations();
    /** @psalm-check-type-exact $_e = BelongsToMany<MechanicSpecialization, Mechanic, Pivot, 'pivot'> */

    $_f = $vehicle->resolvedWorkOrders();
    /** @psalm-check-type-exact $_f = HasMany<WorkOrder, Vehicle> */
}

// `__callStatic()` is overridden, `__call()` is Laravel's.
function resolver_forwarding_instance(ForwardingModel $model): void
{
    $_a = $model->forwardedVehicles();
    /** @psalm-check-type-exact $_a = HasMany<Vehicle, ForwardingModel> */
}

/**
 * @template T of Customer
 * @param T $template
 */
function resolver_receivers(?Customer $maybe, Customer|BaseCollectionCustomer $union, Customer $template, Customer&Countable $both): void
{
    $_f = $both->activeVehicles();
    /** @psalm-check-type-exact $_f = HasMany<Vehicle, Customer> */

    $_a = $maybe?->activeVehicles();
    /** @psalm-check-type-exact $_a = HasMany<Vehicle, Customer>|null */

    $_b = $union->activeVehicles();
    /** @psalm-check-type-exact $_b = HasMany<Vehicle, BaseCollectionCustomer>|HasMany<Vehicle, Customer> */

    $_c = $template->activeVehicles();
    /** @psalm-check-type-exact $_c = HasMany<Vehicle, Customer> */

    $_e = $maybe?->activeVehicles;
    /** @psalm-check-type-exact $_e = Collection<int, Vehicle>|null */
}

function resolver_layout(Vehicle $vehicle, Customer $customer): void
{
    // The registration's `)` on the line after the arrow function's body.
    $_a = $vehicle->nextLineWorkOrders();
    /** @psalm-check-type-exact $_a = HasMany<WorkOrder, Vehicle> */

    // A `?HasMany` native return leaves the body's proof standing.
    $_b = $customer->nullableNativeVehicles;
    /** @psalm-check-type-exact $_b = Collection<int, Vehicle> */
}

function resolver_declared(Customer $customer): void
{
    $_a = $customer->declaredVehicles;
    /** @psalm-check-type-exact $_a = Collection<int, Vehicle> */

    $_b = $customer->declaredVehicles();
    /** @psalm-check-type-exact $_b = HasMany<Vehicle, Customer> */

    $_c = $customer->statementDocVehicle;
    /** @psalm-check-type-exact $_c = Vehicle|null */

    // Declared as built on another model: the call keeps that declaring model.
    $_d = $customer->delegatedWorkOrders();
    /** @psalm-check-type-exact $_d = HasMany<WorkOrder, Vehicle> */

    $_e = $customer->delegatedWorkOrders;
    /** @psalm-check-type-exact $_e = WorkOrderCollection<int, WorkOrder> */
}

function resolver_closure_scope(PseudoMethodModel $model, ScopePredicateModel $scoped): void
{
    // A `self` parameter, in a closure written in the model.
    $_a = $model->selfParamVehicles;
    /** @psalm-check-type-exact $_a = Collection<int, Vehicle> */

    // The overridden `#[Scope]` test only matters to a static call.
    $_b = $scoped->scopePredicateVehicles();
    /** @psalm-check-type-exact $_b = HasMany<Vehicle, ScopePredicateModel> */
}

/**
 * @param Factory<Customer> $customers
 * @param Factory<Vehicle> $vehicles
 */
function resolver_factory(Factory $customers, Factory $vehicles): void
{
    $_a = $customers->hasActiveVehicles(3);
    /** @psalm-check-type-exact $_a = Factory<Customer> */

    $_b = $vehicles->forResolvedOwner(['name' => 'Ada']);
    /** @psalm-check-type-exact $_b = Factory<Vehicle> */
}

// The walk of a dotted path goes on into the related model the closure proves, through resolvers too.
Customer::with('activeVehicles.customer');
Customer::with('activeVehicles.resolvedOwner.vehicles');
Customer::with('activeVehicles.missing');
Customer::with('activeVehicles.resolvedOwner.missing');

function resolver_walk(Customer $customer): void
{
    $customer->load('activeVehicles.unknown');
}
?>
--EXPECTF--
UndefinedModelRelation on line %d: Relation 'missing' is not defined on App\Models\Vehicle.
UndefinedModelRelation on line %d: Relation 'missing' is not defined on App\Models\Customer.
UndefinedModelRelation on line %d: Relation 'unknown' is not defined on App\Models\Vehicle.
