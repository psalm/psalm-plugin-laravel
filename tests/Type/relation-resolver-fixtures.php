<?php

declare(strict_types=1);

/**
 * Loaded via the `autoloader` attribute in psalm-with-optin-custom-issues.xml. Registers the relation
 * resolvers the Relation/*Resolver*.phpt fixtures expect, standing in for what a real Laravel app does in
 * `AppServiceProvider::boot()` (#2487, #2498).
 *
 * Kept apart from macro-fixtures.php: that autoloader also installs global `Relation::morphMap()` entries
 * and macros, which every fixture sharing the opt-in config would then see.
 */

use App\Models\BaseCollectionCustomer;
use App\Models\Customer;
use App\Models\ForwardingModel;
use App\Models\KeylessPermission;
use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\PseudoMethodModel;
use App\Models\ResolverHostModel;
use App\Models\ScopePredicateModel;
use App\Models\Shop;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

require_once __DIR__ . '/layout-relation-resolver-fixtures.php';

Customer::resolveRelationUsing('activeVehicles', static fn(Customer $customer) => $customer->hasMany(Vehicle::class));

// On a final subclass only: a receiver typed as its parent may be that subclass at runtime.
BaseCollectionCustomer::resolveRelationUsing('vipVehicles', static fn(BaseCollectionCustomer $customer) => $customer->hasMany(Vehicle::class));

// Typed from the closure (RelationResolverTypesTest.phpt).
Vehicle::resolveRelationUsing(
    'resolvedOwner',
    static fn(Vehicle $vehicle) => $vehicle->belongsTo(Customer::class, 'customer_id')->where('active', true),
);
Vehicle::resolveRelationUsing(
    'resolvedWorkOrders',
    static fn(Vehicle $vehicle) => $vehicle->id > 0
        ? $vehicle->hasMany(WorkOrder::class)->orWhereIn('vehicle_id', [1])
        : $vehicle->hasMany(WorkOrder::class),
);
Mechanic::resolveRelationUsing('resolvedSpecializations', static fn(Mechanic $mechanic) => $mechanic->belongsToMany(MechanicSpecialization::class));
Customer::resolveRelationUsing('blockVehicles', static function (Customer $customer) {
    return $customer->hasMany(Vehicle::class);
});
Customer::resolveRelationUsing('modelParamVehicles', static fn(Model $model) => $model->hasMany(Vehicle::class));
// A native return that is no single relation object does not stop the body's proof.
Customer::resolveRelationUsing('nullableNativeVehicles', static fn(Customer $customer): ?HasMany => $customer->hasMany(Vehicle::class));
// The body (a delegation) proves nothing: the declared return types it.
/** @return HasMany<Vehicle, Customer> */
Customer::resolveRelationUsing('declaredVehicles', static fn(Customer $customer) => $customer->vehicles());
/** @return HasOne<Vehicle, Customer> */
Customer::resolveRelationUsing('statementDocVehicle', static fn(Customer $customer) => $customer->primaryVehicle());
// Built on another model: the declared return is the call's type as written.
/** @return HasMany<WorkOrder, Vehicle> */
Customer::resolveRelationUsing('delegatedWorkOrders', static fn(Customer $customer) => (new Vehicle())->workOrders());
// Every model, unless it keeps a registry of its own (OwnRegistryModel, TraitRegistryModel).
Model::resolveRelationUsing('everyModelVehicles', static fn(Model $model) => $model->hasMany(Vehicle::class));
// Instance calls only: ForwardingModel overrides `__callStatic()`, ScopePredicateModel its `#[Scope]` test.
ForwardingModel::resolveRelationUsing('forwardedVehicles', static fn(ForwardingModel $model) => $model->hasMany(Vehicle::class));
ScopePredicateModel::resolveRelationUsing('scopePredicateVehicles', static fn(ScopePredicateModel $model) => $model->hasMany(Vehicle::class));
// Closures written in the model (`self` parameter, `static` related class).
PseudoMethodModel::registerResolvers();
// Registered on the final subclass too: only its own receivers are typed.
Customer::resolveRelationUsing('sharedVehicles', static fn(Customer $customer) => $customer->hasMany(Vehicle::class));
BaseCollectionCustomer::resolveRelationUsing('sharedVehicles', static fn(BaseCollectionCustomer $customer) => $customer->hasMany(WorkOrder::class));

// Declines (RelationResolverDeclineTest.phpt): each keeps the base behavior.
Customer::resolveRelationUsing('wrongParamVehicles', static fn(Vehicle $vehicle) => $vehicle->hasMany(WorkOrder::class));
Customer::resolveRelationUsing('untypedVehicles', static fn($customer) => $customer->hasMany(Vehicle::class));
Customer::resolveRelationUsing('notARelation', static fn(Customer $customer) => $customer->getKey());
Customer::resolveRelationUsing('foreignReceiver', static fn(Customer $customer) => (new Vehicle())->hasMany(WorkOrder::class));
Customer::resolveRelationUsing('dynamicRelated', static fn(Customer $customer) => $customer->hasMany($customer->getMorphClass()));
Customer::resolveRelationUsing('nativeOnlyVehicles', static fn(Customer $customer): HasMany => $customer->vehicles());
Customer::resolveRelationUsing('multiStatementVehicles', static function (Customer $customer) {
    $customer = new Customer();

    return $customer->hasMany(Vehicle::class);
});
Customer::resolveRelationUsing('latestVehicle', static fn(Customer $customer) => $customer->hasMany(WorkOrder::class));
Customer::resolveRelationUsing('primary_vehicle', static fn(Customer $customer) => $customer->hasMany(WorkOrder::class));
Shop::resolveRelationUsing('vehicle_owner_exists', static fn(Shop $shop) => $shop->hasMany(Vehicle::class));
KeylessPermission::resolveRelationUsing('allowed', static fn(KeylessPermission $permission) => $permission->hasMany(Vehicle::class));
PseudoMethodModel::resolveRelationUsing('instancePseudo', static fn(PseudoMethodModel $model) => $model->hasMany(Vehicle::class));
PseudoMethodModel::resolveRelationUsing('staticPseudo', static fn(PseudoMethodModel $model) => $model->hasMany(Vehicle::class));
PseudoMethodModel::resolveRelationUsing('contractPseudo', static fn(PseudoMethodModel $model) => $model->hasMany(Vehicle::class));
// A subclass (MagicCallModel) overrides `__call()`.
ResolverHostModel::resolveRelationUsing('hostVehicles', static fn(ResolverHostModel $model) => $model->hasMany(Vehicle::class));
// A subclass (RelationOverridingCustomer) declares a method of the name.
Customer::resolveRelationUsing('overriddenVehicles', static fn(Customer $customer) => $customer->hasMany(Vehicle::class));
Customer::resolveRelationUsing('0', static fn(Customer $customer) => $customer->hasMany(Vehicle::class));
Customer::resolveRelationUsing(
    'swappedReceiver',
    static fn(Customer $customer) => ($customer = new Vehicle())->exists
        ? $customer->hasMany(WorkOrder::class)
        : $customer->hasMany(WorkOrder::class),
);
/** @return HasMany<Vehicle, $this> */
Customer::resolveRelationUsing('declaredThisVehicles', static fn(Customer $customer) => $customer->vehicles());
Customer::resolveRelationUsing('callableVehicles', PseudoMethodModel::customerVehicles(...));

// Known limitations (RelationResolver*KnownLimitation.phpt).
Customer::resolveRelationUsing('delegatingVehicles', static fn(Customer $customer) => $customer->vehicles()->where('active', true));
Customer::resolveRelationUsing('latest', static fn(Customer $customer) => $customer->hasMany(Vehicle::class));
Customer::resolveRelationUsing('ofName', static fn(Customer $customer) => $customer->hasMany(Vehicle::class));
