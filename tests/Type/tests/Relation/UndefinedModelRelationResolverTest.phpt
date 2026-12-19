--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm-with-optin-custom-issues.xml
--FILE--
<?php declare(strict_types=1);

use App\Models\BaseCollectionCustomer;
use App\Models\Customer;
use App\Models\OwnRegistryModel;
use App\Models\Vehicle;

/**
 * Relations registered with `Model::resolveRelationUsing()` while the app boots are defined
 * (see relation-resolver-fixtures.php), so the rule stays silent for them. Laravel looks the name up with its exact
 * case, on the registering class and its subclasses. See
 * https://github.com/psalm/psalm-plugin-laravel/issues/2487
 */

// Registered on Customer.
Customer::with('activeVehicles');
Customer::query()->whereHas('activeVehicles');

// The walk of a dotted path goes on into the related model the closure builds.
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
Vehicle::with('activeVehicles');

// The resolver registry is case-sensitive.
Customer::with('ActiveVehicles');

// A model that redeclares the registry reads its own empty slot, not the one the registrations went to
// (`everyModelVehicles` is registered on Model).
OwnRegistryModel::with('everyModelVehicles');

// A subclass registration does not reach an unrelated model.
Vehicle::with('vipVehicles');
?>
--EXPECTF--
UndefinedModelRelation on line %d: Relation 'anything' is not defined on App\Models\Vehicle.
UndefinedModelRelation on line %d: Relation 'activeVehicles' is not defined on App\Models\Vehicle.
UndefinedModelRelation on line %d: Relation 'ActiveVehicles' is not defined on App\Models\Customer.
UndefinedModelRelation on line %d: Relation 'everyModelVehicles' is not defined on App\Models\OwnRegistryModel.
UndefinedModelRelation on line %d: Relation 'vipVehicles' is not defined on App\Models\Vehicle.
