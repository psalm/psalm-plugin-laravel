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
                                               \Psalm\Testing\assertType('string', $_);
}

function builder_macro_without_a_declared_type(Customer $customer): void
{
    $_ = $customer->vehicles()->untypedBuilderMacro();
                                              \Psalm\Testing\assertType('mixed', $_);
}

function builder_macro_declared_union(Customer $customer): void
{
    $_ = $customer->vehicles()->nullableBuilderMacro(true);
                                                     \Psalm\Testing\assertType('Builder|null', $_);
}

function relation_macro_declared_scalar(Customer $customer): void
{
    $_ = $customer->vehicles()->countRelationMacro();
                                            \Psalm\Testing\assertType('int', $_);
}

/** `Relation::__call()` returns what a Relation macro returns: a builder stays a builder. */
function relation_macro_declared_builder(Customer $customer): void
{
    $_ = $customer->vehicles()->queryRelationMacro();
                                                \Psalm\Testing\assertType('Builder', $_);
}

/** The receiver is no HasMany, so the macro cannot be returning it. */
function relation_macro_declared_another_relation_class(Vehicle $vehicle): void
{
    $_ = $vehicle->customer()->hasManyRelationMacro();
                                                \Psalm\Testing\assertType('HasMany', $_);
}

/** Laravel binds `$this` only for a non-static Closure: any other callable cannot return the object it runs on. */
function builder_macro_static_closure(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundStaticBuilderMacro();
                                                \Psalm\Testing\assertType('Builder', $_);
}

function builder_macro_array_callable(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundArrayBuilderMacro();
                                                \Psalm\Testing\assertType('Builder', $_);
}

function relation_macro_static_closure(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundStaticRelationMacro();
                                                 \Psalm\Testing\assertType('Relation', $_);
}

function relation_macro_invokable_object(Customer $customer): void
{
    $_ = $customer->vehicles()->unboundInvokableRelationMacro();
                                                 \Psalm\Testing\assertType('Relation', $_);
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
                                                      
    $_query = $relation->fluentQueryMacro('created_at'); \Psalm\Testing\assertType('Builder', $_builder);
                                                                               \Psalm\Testing\assertType('Illuminate\\Database\\Query\\Builder', $_query);
}

/**
 * Either model's custom builder or scopes may hold the name.
 *
 * @param HasMany<App\Models\WorkOrder|Vehicle, Customer> $relation
 */
function union_of_related_models(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
                                                \Psalm\Testing\assertType('Builder', $_);
}

/**
 * @param HasMany<*, Customer> $relation
 */
function star_projected_related_model(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
                                                \Psalm\Testing\assertType('Builder', $_);
}

/**
 * @template TRelation of HasMany<Vehicle, Customer>
 * @param TRelation $relation
 */
function template_receiver(HasMany $relation): void
{
    $_ = $relation->fluentBuilderMacro('created_at');
                                                \Psalm\Testing\assertType('Builder', $_);
}

/** Not a relation: the Eloquent builder keeps what the macro declares. */
function builder_receiver(): void
{
    $_ = Customer::query()->fluentBuilderMacro('created_at');
                                                \Psalm\Testing\assertType('Builder', $_);
}

/** A first-class callable is not a call: Psalm asks no return type provider for it. */
function first_class_callable(Customer $customer): void
{
    $_ = $customer->vehicles()->fluentBuilderMacro(...);
                                                                \Psalm\Testing\assertType('Closure(string):Builder', $_);
}
?>
