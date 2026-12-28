<?php declare(strict_types=1);

use App\Models\BaseCollectionCustomer;
use App\Models\Customer;
use App\Models\Vehicle;

/** Declares its own `$relationResolvers` slot, so Laravel never consults the map `Model` registrations land in. */
final class RedeclaringResolverCustomer extends Customer
{
    /** @var array<string, array<string, \Closure>> */
    protected static $relationResolvers = [];
}

/**
 * Relations registered with `Model::resolveRelationUsing()` while the app boots are defined
 * (see relation-resolver-fixtures.php), so the rule stays silent for them. Laravel looks the name up with its exact
 * case, on the registering class and its subclasses. See
 * https://github.com/psalm/psalm-plugin-laravel/issues/2487
 */

// Registered on Customer.
Customer::with('activeVehicles');
Customer::query()->whereHas('activeVehicles');

// The walk of a dotted path stops after a resolver segment: the closure's related model is not typed.
Customer::with('activeVehicles.anything');

function resolver_relation_on_instance(Customer $customer): void
{
    $customer->load('activeVehicles');

    // Registered on a subclass only: a Customer receiver may be that subclass at runtime.
    $customer->load('vipVehicles');
}

// Inherited by a subclass of the registering class.
BaseCollectionCustomer::with('activeVehicles');

// Registered on Customer, not on Vehicle.
Vehicle::with('activeVehicles'); // error: UndefinedModelRelation "Relation 'activeVehicles' is not defined on App\Models\Vehicle."

// The resolver registry is case-sensitive.
Customer::with('ActiveVehicles'); // error: UndefinedModelRelation "Relation 'ActiveVehicles' is not defined on App\Models\Customer."

// A model that redeclares the registry reads its own empty slot, not the one the registrations went to.
RedeclaringResolverCustomer::with('activeVehicles'); // error: UndefinedModelRelation "Relation 'activeVehicles' is not defined on RedeclaringResolverCustomer."

// A subclass registration does not reach an unrelated model.
Vehicle::with('vipVehicles'); // error: UndefinedModelRelation "Relation 'vipVehicles' is not defined on App\Models\Vehicle."
?>
