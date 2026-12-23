<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A macro declared to return its own host, called through a relation, gives the receiver relation: an Eloquent
 * Builder macro because `Relation::__call()` swaps the builder it wraps for itself, a Relation macro because it
 * runs on the relation. The macros are registered in tests/Type/macro-fixtures.php.
 */
function builder_macro_declared_builder(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentBuilderMacro('created_at');
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

function builder_macro_docblock_builder(Customer $customer): void
{
    $_ = $customer->vehicles()->docblockBuilderMacro();
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

function builder_macro_keeps_the_related_model(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentBuilderMacro('created_at')->get();
                                                                                              \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Collection<int, Vehicle>', $_);
}

function builder_macro_on_belongs_to(Vehicle $vehicle): void
{
    $_ = $vehicle->customer()->fluentBuilderMacro('created_at');
                                                                     \Psalm\Testing\assertType('BelongsTo<Customer, Vehicle>', $_);
}

function relation_macro_declared_relation(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentRelationMacro('created_at');
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

/** One name registered on both hosts (larastan/larastan#2657). */
function macro_on_builder_and_relation(Customer $customer): void
{
    $_ = $customer->vehicles()->latestFirst('created_at')->orderBy('id');
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

function relation_macro_declared_receiver_class(Customer $customer): void
{
    $_ = $customer->vehicles()->hasManyRelationMacro();
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

/** `Eloquent\Builder::__call()` discards what a Query\Builder macro returns and returns itself. */
function query_builder_macro_is_always_the_relation(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentQueryMacro('created_at');
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

function query_builder_macro_declared_scalar(Customer $customer): void
{
    $_ = $customer->vehicles()->countQueryMacro();
                                                                   \Psalm\Testing\assertType('HasMany<Vehicle, Customer>', $_);
}

interface RelationMacroMarker
{
    public function marker(): int;
}

/**
 * @param HasMany<Vehicle, Customer>&RelationMacroMarker $relation
 */
function intersection_receiver_keeps_its_intersection(HasMany $relation): void
{
    $_builder = $relation->fluentBuilderMacro('created_at');
                                                                                             
    $_static = $relation->staticRelationMacro('created_at'); \Psalm\Testing\assertType('HasMany<Vehicle, Customer>&RelationMacroMarker', $_builder);
                                                                                             \Psalm\Testing\assertType('HasMany<Vehicle, Customer>&RelationMacroMarker', $_static);
}

/**
 * @param HasMany<Vehicle, Customer>|BelongsTo<Customer, Vehicle> $relation
 */
function each_alternative_of_a_union_stays_itself(HasMany|BelongsTo $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
                                                                                                \Psalm\Testing\assertType('BelongsTo<Customer, Vehicle>|HasMany<Vehicle, Customer>', $_);
}

/**
 * @param HasMany<Vehicle, Customer>|HasMany<App\Models\WorkOrder, Vehicle> $relation
 */
function each_alternative_of_one_relation_class_keeps_its_own_arguments(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
                                                                                                          \Psalm\Testing\assertType('HasMany<App\\Models\\WorkOrder, Vehicle>|HasMany<Vehicle, Customer>', $_);
}
?>
