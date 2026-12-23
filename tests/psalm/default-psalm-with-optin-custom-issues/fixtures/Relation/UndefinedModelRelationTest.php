<?php declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Validate relation names passed to with()/load()/has()/whereHas()/... against the
 * resolved model. See https://github.com/psalm/psalm-plugin-laravel/issues/643
 */

// String, static call (real static Model::with).
Customer::with('nonExistentRelation'); // error: UndefinedModelRelation "Relation 'nonExistentRelation' is not defined on App\Models\Customer."

// Magic static call (has() forwards through Model::__callStatic).
Customer::query()->has('missingHasRelation'); // error: UndefinedModelRelation "Relation 'missingHasRelation' is not defined on App\Models\Customer."

// Instance builder call.
Customer::query()->with('typoWith'); // error: UndefinedModelRelation "Relation 'typoWith' is not defined on App\Models\Customer."

// without() still accepts relationship names; an unknown key is usually a typo
// even though Laravel treats removing an absent eager-load key as a no-op.
Customer::query()->without('typoWithout'); // error: UndefinedModelRelation "Relation 'typoWithout' is not defined on App\Models\Customer."

// whereHas on a builder.
Customer::query()->whereHas('typoWhereHas'); // error: UndefinedModelRelation "Relation 'typoWhereHas' is not defined on App\Models\Customer."

// whereRelation (relation + column constraint).
Customer::query()->whereRelation('typoWhereRelation', 'active'); // error: UndefinedModelRelation "Relation 'typoWhereRelation' is not defined on App\Models\Customer."

// Dot-notation: 'vehicles' is valid (HasMany<Vehicle>), the second segment is
// resolved against Vehicle and is undefined there.
Customer::with('vehicles.typoOnVehicle'); // error: UndefinedModelRelation "Relation 'typoOnVehicle' is not defined on App\Models\Vehicle."

// Array (list) syntax: each element checked.
Customer::with(['vehicles', 'typoInArray']); // error: UndefinedModelRelation "Relation 'typoInArray' is not defined on App\Models\Customer."

// Array (keyed/closure) syntax: the key is the relation name. The closure param is
// typed Relation to match the with() stub's callable signature.
Customer::with(['typoKeyed' => function (Relation $query): void { // error: UndefinedModelRelation "Relation 'typoKeyed' is not defined on App\Models\Customer."
    $query->getResults();
}]);

// Select syntax: the ':columns' part is stripped before checking.
Customer::with('typoSelect:id,name'); // error: UndefinedModelRelation "Relation 'typoSelect' is not defined on App\Models\Customer."

// ':columns' on a key paired with a Closure is NOT parsed by Laravel (the key is looked up
// verbatim), so the relation is reported with the verbatim name and a fix hint.
Customer::with(['vehicles:id,name' => fn (Relation $query) => $query]); // error: UndefinedModelRelation "Relation 'vehicles:id,name' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."
Customer::with(['vehicles:id' => function (Relation $query): void { // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."
    $query->getResults();
}]);
Customer::query()->with(['vehicles:id' => fn (Relation $query) => $query]); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."
// Dot-notation still splits: the verbatim ':columns' lands on the last (or an inner) segment.
Customer::with(['vehicles.workOrders:id' => fn (Relation $query) => $query]); // error: UndefinedModelRelation "Relation 'workOrders:id' is not defined on App\Models\Vehicle: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."
Customer::with(['vehicles:id.workOrders' => fn (Relation $query) => $query]); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."
// Builder::with($relations, $callback) wraps the pair as [$relations => $callback].
Customer::query()->with('vehicles:id', fn (Relation $query) => $query); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."
Customer::query()->with(callback: fn (Relation $query) => $query, relations: 'vehicles:id'); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."

// Relationship existence queries never parse ':columns' (the name is looked up verbatim), so the
// suffix is reported with a hint to remove it.
Customer::query()->has('vehicles:id'); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' in a relationship existence query; remove the suffix."
Customer::query()->whereHas('vehicles:id', fn (Relation $q) => $q); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' in a relationship existence query; remove the suffix."
Customer::query()->has('vehicles.workOrders:id'); // error: UndefinedModelRelation "Relation 'workOrders:id' is not defined on App\Models\Vehicle: Laravel does not parse ':columns' in a relationship existence query; remove the suffix."
Customer::query()->whereRelation('vehicles:id', 'make', 'x'); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' in a relationship existence query; remove the suffix."
Customer::query()->whereHas(relation: 'vehicles:id'); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' in a relationship existence query; remove the suffix."

function undefined_relations_on_model_instance(Customer $c): void
{
    $c->load(['vehicles:id' => fn (Relation $query) => $query]); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."
    $c->loadMissing(['vehicles:id' => fn (Relation $query) => $query]); // error: UndefinedModelRelation "Relation 'vehicles:id' is not defined on App\Models\Customer: Laravel does not parse ':columns' on a relation paired with a constraint closure; select the columns inside the closure."

    // load() on a loaded model.
    $c->load('typoLoad'); // error: UndefinedModelRelation "Relation 'typoLoad' is not defined on App\Models\Customer."

    // loadCount() — first arg is the relation, must still be validated.
    $c->loadCount('typoCount'); // error: UndefinedModelRelation "Relation 'typoCount' is not defined on App\Models\Customer."

    // Aggregate ` as alias` clause is stripped, so a typo before ` as ` still fires.
    $c->loadCount('typoAggregate as cnt'); // error: UndefinedModelRelation "Relation 'typoAggregate' is not defined on App\Models\Customer."

    // Relation receiver: $c->vehicles() is Relation<Vehicle>, so the name is
    // resolved against Vehicle.
    $c->vehicles()->with('typoOnRelation'); // error: UndefinedModelRelation "Relation 'typoOnRelation' is not defined on App\Models\Vehicle."
}
?>
