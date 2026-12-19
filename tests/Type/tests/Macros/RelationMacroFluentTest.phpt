--FILE--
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
    /** @psalm-check-type-exact $_ = HasMany<Vehicle, Customer> */
}

function builder_macro_docblock_builder(Customer $customer): void
{
    $_ = $customer->vehicles()->docblockBuilderMacro();
    /** @psalm-check-type-exact $_ = HasMany<Vehicle, Customer> */
}

function builder_macro_keeps_the_related_model(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentBuilderMacro('created_at')->get();
    /** @psalm-check-type-exact $_ = Illuminate\Database\Eloquent\Collection<int, Vehicle> */
}

function builder_macro_on_belongs_to(Vehicle $vehicle): void
{
    $_ = $vehicle->customer()->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_ = BelongsTo<Customer, Vehicle> */
}

function relation_macro_declared_relation(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentRelationMacro('created_at');
    /** @psalm-check-type-exact $_ = HasMany<Vehicle, Customer> */
}

/** One name registered on both hosts (larastan/larastan#2657). */
function macro_on_builder_and_relation(Customer $customer): void
{
    $_ = $customer->vehicles()->latestFirst('created_at')->orderBy('id');
    /** @psalm-check-type-exact $_ = HasMany<Vehicle, Customer> */
}

function relation_macro_declared_receiver_class(Customer $customer): void
{
    $_ = $customer->vehicles()->hasManyRelationMacro();
    /** @psalm-check-type-exact $_ = HasMany<Vehicle, Customer> */
}

/** `Eloquent\Builder::__call()` discards what a Query\Builder macro returns and returns itself. */
function query_builder_macro_is_always_the_relation(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentQueryMacro('created_at');
    /** @psalm-check-type-exact $_ = HasMany<Vehicle, Customer> */
}

function query_builder_macro_declared_scalar(Customer $customer): void
{
    $_ = $customer->vehicles()->countQueryMacro();
    /** @psalm-check-type-exact $_ = HasMany<Vehicle, Customer> */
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
    /** @psalm-check-type-exact $_builder = HasMany<Vehicle, Customer>&RelationMacroMarker */
    $_static = $relation->staticRelationMacro('created_at');
    /** @psalm-check-type-exact $_static = HasMany<Vehicle, Customer>&RelationMacroMarker */
}

/**
 * @param HasMany<Vehicle, Customer>|BelongsTo<Customer, Vehicle> $relation
 */
function each_alternative_of_a_union_stays_itself(HasMany|BelongsTo $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_ = BelongsTo<Customer, Vehicle>|HasMany<Vehicle, Customer> */
}

/**
 * @param HasMany<Vehicle, Customer>|HasMany<App\Models\WorkOrder, Vehicle> $relation
 */
function each_alternative_of_one_relation_class_keeps_its_own_arguments(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_ = HasMany<App\Models\WorkOrder, Vehicle>|HasMany<Vehicle, Customer> */
}
?>
--EXPECTF--
