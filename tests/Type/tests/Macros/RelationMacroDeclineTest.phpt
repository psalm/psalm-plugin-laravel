--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Whatever a macro does not declare to be its own host keeps its declared type. */
function builder_macro_declared_scalar(Customer $customer): void
{
    $_ = $customer->vehicles()->testBuilderMacro();
    /** @psalm-check-type-exact $_ = string */
}

function builder_macro_without_a_declared_type(Customer $customer): void
{
    $_ = $customer->vehicles()->untypedBuilderMacro();
    /** @psalm-check-type-exact $_ = mixed */
}

function builder_macro_declared_union(Customer $customer): void
{
    $_ = $customer->vehicles()->nullableBuilderMacro(true);
    /** @psalm-check-type-exact $_ = Builder|null */
}

function relation_macro_declared_scalar(Customer $customer): void
{
    $_ = $customer->vehicles()->countRelationMacro();
    /** @psalm-check-type-exact $_ = int */
}

/** `Relation::__call()` returns what a Relation macro returns: a builder stays a builder. */
function relation_macro_declared_builder(Customer $customer): void
{
    $_ = $customer->vehicles()->queryRelationMacro();
    /** @psalm-check-type-exact $_ = Builder */
}

/** The receiver is no HasMany, so the macro cannot be returning it. */
function relation_macro_declared_another_relation_class(Vehicle $vehicle): void
{
    $_ = $vehicle->customer()->hasManyRelationMacro();
    /** @psalm-check-type-exact $_ = HasMany */
}

/** Laravel binds `$this` only for a non-static Closure: any other callable cannot return the object it runs on. */
function builder_macro_static_closure(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundStaticBuilderMacro();
    /** @psalm-check-type-exact $_ = Builder */
}

function builder_macro_array_callable(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundArrayBuilderMacro();
    /** @psalm-check-type-exact $_ = Builder */
}

function relation_macro_static_closure(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundStaticRelationMacro();
    /** @psalm-check-type-exact $_ = Relation */
}

function relation_macro_invokable_object(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundInvokableRelationMacro();
    /** @psalm-check-type-exact $_ = Relation */
}

/** `Eloquent\Builder::__call()` would discard the result, but the exception the macro throws propagates. */
function query_builder_macro_declared_never(Customer $customer): never
{
    $customer->vehicles()->neverQueryMacro();
}

/**
 * `MorphTo::__call()` returns itself only for a `BadMethodCallException`, so the macro may still not return.
 *
 * @param Illuminate\Database\Eloquent\Relations\MorphTo<Vehicle, Customer> $relation
 */
function query_builder_macro_declared_never_on_morph_to(Illuminate\Database\Eloquent\Relations\MorphTo $relation): never
{
    $relation->neverQueryMacro();
}

/**
 * The related model is unknown, so its custom builder or scopes may hold the name: which method PHP runs is not
 * established. Psalm gives a relation written without type arguments their bounds.
 */
function relation_without_type_arguments(HasMany $relation): void
{
    $_builder = $relation->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_builder = Builder */
    $_query = $relation->fluentQueryMacro('created_at');
    /** @psalm-check-type-exact $_query = Illuminate\Database\Query\Builder */
}

/**
 * Either model's custom builder or scopes may hold the name.
 *
 * @param HasMany<App\Models\WorkOrder|Vehicle, Customer> $relation
 */
function union_of_related_models(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_ = Builder */
}

/**
 * @param HasMany<*, Customer> $relation
 */
function star_projected_related_model(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_ = Builder */
}

/**
 * @template TRelation of HasMany<Vehicle, Customer>
 * @param TRelation $relation
 */
function template_receiver(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_ = Builder */
}

/** Not a relation: the Eloquent builder keeps what the macro declares. */
function builder_receiver(): void
{
    $_ = Customer::query()->fluentBuilderMacro('created_at');
    /** @psalm-check-type-exact $_ = Builder */
}

/** A first-class callable is not a call: Psalm asks no return type provider for it. */
function first_class_callable(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentBuilderMacro(...);
    /** @psalm-check-type-exact $_ = Closure(string):Builder */
}
?>
--EXPECTF--
