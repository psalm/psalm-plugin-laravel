<?php declare(strict_types=1);

use App\Builders\BuilderMacroModelBuilder;
use App\Builders\VehicleBuilder;
use App\Builders\InvoiceBuilder;
use App\Builders\MechanicBuilder;
use App\Builders\WorkOrderBuilder;
use App\Collections\InvoiceCollection;
use App\Collections\WorkOrderCollection;
use App\Models\BuilderMacroModel;
use App\Models\Vehicle;
use App\Models\Invoice;
use App\Models\Mechanic;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Tests that models with custom query builders return the correct builder type
 * instead of base Eloquent\Builder.
 *
 * Three detection patterns are tested:
 * 1. #[UseEloquentBuilder] attribute (Laravel 12+) — WorkOrder model
 * 2. newEloquentBuilder() override with native return type — Vehicle model
 * 3. protected static string $builder property override (all Laravel versions) — Mechanic model
 *
 * @see https://laravel-news.com/defining-a-dedicated-query-builder-in-laravel-12-with-php-attributes
 */

/** WorkOrder::query() returns the custom builder, not base Builder. */
function test_query_returns_custom_builder(): void
{
    $_result = WorkOrder::query();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Instance query-construction methods return the custom builder too. */
function test_instance_query_construction_methods_return_custom_builder(WorkOrder $workOrder, QueryBuilder $query): void
{
    $_newEloquentBuilder = $workOrder->newEloquentBuilder($query);
                                                                                     

    $_newQuery = $workOrder->newQuery(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_newEloquentBuilder);
                                                                           

    $_newModelQuery = $workOrder->newModelQuery(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_newQuery);
                                                                                

    $_globalScopes = $workOrder->registerGlobalScopes($workOrder->newModelQuery()); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_newModelQuery);
                                                                               

    $_withoutRelationships = $workOrder->newQueryWithoutRelationships(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_globalScopes);
                                                                                       

    $_withoutScopes = $workOrder->newQueryWithoutScopes(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_withoutRelationships);
                                                                                

    $_withoutScope = $workOrder->newQueryWithoutScope('soft_deleting'); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_withoutScopes);
                                                                               

    $_forRestoration = $workOrder->newQueryForRestoration(1); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_withoutScope);
                                                                                 

    $_customMethod = $workOrder->newQuery()->whereCompleted(); \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_forRestoration);
                                                                                \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_customMethod);
}

/** Custom builder methods are accessible via query(). */
function test_custom_method_via_query(): void
{
    $_result = WorkOrder::query()->whereCompleted();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Chaining custom builder method to terminal get(). */
function test_custom_method_chain_to_get(): void
{
    $_result = WorkOrder::query()->whereCompleted()->get();
                                                                                  \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $_result);
}

/** Multiple custom builder methods can be chained. */
function test_chain_multiple_custom_methods(): void
{
    $_result = WorkOrder::query()->whereCompleted()->wherePending();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Custom builder method chained into a base Builder method preserves the custom builder. */
function test_custom_method_chain_to_base_builder_method(): void
{
    $_result = WorkOrder::query()->whereCompleted()->where('priority', 1);
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/**
 * Base Builder methods still work on the custom builder.
 *
 * Fluent Builder methods preserve the concrete custom builder type.
 */
function test_base_builder_methods_preserve_custom_builder(): void
{
    $_result = WorkOrder::query()->where('title', 'Hello');
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Base Builder methods preserve custom builder type via static model forwarding. */
function test_base_builder_static_methods_preserve_custom_builder(): void
{
    $_result = WorkOrder::where('title', 'Hello');
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Base Builder methods preserve custom builder type via instance model forwarding. */
function test_base_builder_instance_methods_preserve_custom_builder(): void
{
    $_result = (new WorkOrder())->where('title', 'Hello');
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Custom builder methods accessible via static call on the model. */
function test_custom_method_via_static_call(): void
{
    $_result = WorkOrder::whereCompleted();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Static call chain: custom method -> get(). */
function test_static_custom_method_chain_to_get(): void
{
    $_result = WorkOrder::whereCompleted()->get();
                                                                                  \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $_result);
}

/** Regression: standard query methods still work via static call. */
function test_static_where_still_works(): void
{
    $_result = WorkOrder::where('title', 'Hello')->get();
                                                                                  \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $_result);
}

/** Terminal method first() preserves model type through custom builder. */
function test_first_via_custom_builder(): void
{
    $_result = WorkOrder::query()->whereCompleted()->first();
                                                             \Psalm\Testing\assertType('WorkOrder|null', $_result);
}

/** Terminal method find() preserves model type through custom builder. */
function test_find_via_custom_builder(): void
{
    $_result = WorkOrder::query()->whereCompleted()->find(1);
                                                             \Psalm\Testing\assertType('WorkOrder|null', $_result);
}

/**
 * Query\Builder-only method (whereIn) works via static call on custom builder model.
 *
 * Goes through the __callStatic -> executeFakeCall proxy path; custom builder methods
 * (whereCompleted) go through getReturnTypeForForwardedMethod. Both give WorkOrderBuilder<WorkOrder>.
 */
function test_query_builder_method_via_static_call(): void
{
    $_result = WorkOrder::whereIn('id', [1, 2, 3]);
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Custom method with parameters — exercises the getMethodParams provider path. */
function test_custom_method_with_params(): void
{
    $_result = WorkOrder::query()->whereByMechanic(42);
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Custom method with params via static call. */
function test_custom_method_with_params_static(): void
{
    $_result = WorkOrder::whereByMechanic(42);
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Legacy scope on model with custom builder returns WorkOrderBuilder<WorkOrder> via static call. */
function test_scope_on_custom_builder_model(): void
{
    $_result = WorkOrder::urgent();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Legacy scope on model with custom builder via builder instance. */
function test_scope_on_custom_builder_via_query(): void
{
    $_result = WorkOrder::query()->urgent();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Scope chained with a custom builder method. */
function test_scope_chain_with_custom_method(): void
{
    $_result = WorkOrder::query()->urgent()->whereCompleted();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Scope chained to terminal get(). */
function test_scope_chain_to_get(): void
{
    $_result = WorkOrder::query()->urgent()->get();
                                                                                  \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $_result);
}

/** Modern #[Scope] attribute on model with custom builder via builder instance. */
function test_scope_attribute_on_custom_builder_via_query(): void
{
    $_result = WorkOrder::query()->completed();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/**
 * TRUE positive: WorkOrder::completed() is a PUBLIC #[Scope] called statically. PHP raises
 * `Error: Non-static method ... cannot be called statically` for an accessible non-static method
 * BEFORE __callStatic is consulted, so this is a runtime fatal, not a forwarded scope call —
 * InvalidStaticInvocation is correct. Same true-positive case as Customer::verified() in
 * StaticBuilderMethodsTest::test_public_scope_attribute_static_is_invalid (the custom builder
 * makes no difference: the static dispatch fatals before any builder is involved).
 */
function test_public_scope_attribute_static_is_invalid_on_custom_builder(): void
{
    $_result = WorkOrder::completed(); // error: AssignmentToVoid "Cannot assign $_result to type void", InvalidStaticInvocation "Method App\Models\WorkOrder::completed is not static, but is called statically", TooFewArguments "Too few arguments for App\Models\WorkOrder::completed - expecting query to be passed"
}

/** Scope with parameters via builder instance — exercises getScopeParams path. */
function test_scope_with_params_on_custom_builder_via_query(): void
{
    $_result = WorkOrder::query()->byStatus('closed');
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Negative test: nonexistent methods on builder instance must still be reported. */
function test_nonexistent_method_on_custom_builder_instance(): void
{
    $_result = WorkOrder::query()->completelyFakeMethod(); // error: UndefinedMagicMethod "Magic method App\Builders\WorkOrderBuilder::completelyfakemethod does not exist"
}

// -----------------------------------------------------------------------
// SoftDeletes trait methods on custom builder
// WorkOrder uses both #[UseEloquentBuilder(WorkOrderBuilder::class)] and SoftDeletes.
// The @method static annotations on SoftDeletes (withTrashed, onlyTrashed,
// withoutTrashed) must return WorkOrderBuilder<WorkOrder>, not base Builder<WorkOrder>.
// See https://github.com/psalm/psalm-plugin-laravel/issues/631
// -----------------------------------------------------------------------

/** Static call: trait-declared builder method returns custom builder. */
function test_soft_deletes_with_trashed_static(): void
{
    $_result = WorkOrder::withTrashed();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Static call: onlyTrashed also returns custom builder. */
function test_soft_deletes_only_trashed_static(): void
{
    $_result = WorkOrder::onlyTrashed();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Static call: withoutTrashed also returns custom builder. */
function test_soft_deletes_without_trashed_static(): void
{
    $_result = WorkOrder::withoutTrashed();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Builder instance call: withTrashed on custom builder. */
function test_soft_deletes_with_trashed_via_query(): void
{
    $_result = WorkOrder::query()->withTrashed();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Builder instance call: onlyTrashed on custom builder. */
function test_soft_deletes_only_trashed_via_query(): void
{
    $_result = WorkOrder::query()->onlyTrashed();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Builder instance call: chaining trait method with custom builder method. */
function test_soft_deletes_chain_with_custom_method(): void
{
    $_result = WorkOrder::query()->withTrashed()->whereCompleted();
                                                                          \Psalm\Testing\assertType('WorkOrderBuilder<WorkOrder>', $_result);
}

/** Builder instance call: chaining trait method to terminal get(). */
function test_soft_deletes_chain_to_get(): void
{
    $_result = WorkOrder::query()->withTrashed()->get();
                                                                                  \Psalm\Testing\assertType('WorkOrderCollection<int, WorkOrder>', $_result);
}

/**
 * restoreOrCreate returns the model type (static), not the builder — must NOT be remapped.
 */
function test_soft_deletes_restore_or_create_returns_model(): void
{
    $_result = WorkOrder::restoreOrCreate(['slug' => 'test']);
                                                        \Psalm\Testing\assertType('WorkOrder', $_result);
}

/** createOrRestore also returns the model type, not the builder. */
function test_soft_deletes_create_or_restore_returns_model(): void
{
    $_result = WorkOrder::createOrRestore(['slug' => 'test']);
                                                        \Psalm\Testing\assertType('WorkOrder', $_result);
}

// -----------------------------------------------------------------------
// newEloquentBuilder() override pattern (pre-Laravel 12)
// Vehicle model overrides newEloquentBuilder() with a native return type.
// -----------------------------------------------------------------------

/** Vehicle::query() returns the custom builder via newEloquentBuilder() override. */
function test_new_eloquent_builder_query(): void
{
    $_result = Vehicle::query();
                                                                      \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_result);
}

/** Vehicle::newQuery() returns the custom builder via newEloquentBuilder() override. */
function test_new_eloquent_builder_instance_new_query(Vehicle $vehicle): void
{
    $_result = $vehicle->newQuery();
                                                                      \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_result);
}

/** Custom builder methods work via query() on newEloquentBuilder model. */
function test_new_eloquent_builder_custom_method(): void
{
    $_result = Vehicle::query()->whereElectric();
                                                                      \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_result);
}

/** Custom builder methods work via static call on newEloquentBuilder model. */
function test_new_eloquent_builder_static_call(): void
{
    $_result = Vehicle::whereElectric();
                                                                      \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_result);
}

/** Terminal method through newEloquentBuilder custom builder. */
function test_new_eloquent_builder_terminal(): void
{
    $_result = Vehicle::query()->whereElectric()->get();
                                                                       \Psalm\Testing\assertType('Collection<int, Vehicle>', $_result);
}

/** Scope on newEloquentBuilder model via builder instance. */
function test_scope_on_new_eloquent_builder_via_query(): void
{
    $_result = Vehicle::query()->byMake('Toyota');
                                                                      \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_result);
}

/** Vehicle::with() is static::query()->with(), so it returns the custom builder (issue #1678). */
function test_with_returns_custom_builder(): void
{
    $_result = Vehicle::with('customer');
                                                                     

    $_chained = Vehicle::with(['customer'])->whereElectric(); \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_result);
                                                                       \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_chained);
}

/** Models without a custom builder keep the stub's Builder<static> from with(). */
function test_with_keeps_base_builder_without_custom_builder(): void
{
    $_result = \App\Models\Customer::with('vehicles');
                                                                            \Psalm\Testing\assertType('Builder<\\App\\Models\\Customer>', $_result);
}

/**
 * A template-typed receiver must keep its template: rebuilding the builder from the bound class
 * would yield CovariantNonFinalCustomBuilder<Model&static> and reject `@return Builder<T>`.
 *
 * @template T of \App\Models\CovariantNonFinalCustomBuilderModel
 * @param class-string<T> $class
 * @return Builder<T>
 */
function test_with_keeps_template_via_class_string(string $class): Builder
{
    return $class::with('x');
}

/**
 * @template T of \App\Models\CovariantNonFinalCustomBuilderModel
 * @param T $model
 * @return Builder<T>
 */
function test_with_keeps_template_via_static_call_on_instance(\App\Models\CovariantNonFinalCustomBuilderModel $model): Builder
{
    return $model::with('x');
}

/**
 * @template T of \App\Models\CovariantNonFinalCustomBuilderModel
 * @param T $model
 * @return Builder<T>
 */
function test_with_keeps_template_via_instance_call(\App\Models\CovariantNonFinalCustomBuilderModel $model): Builder
{
    return $model->with('x');
}

/** A union of concrete models resolves each member to its own builder. */
function test_with_on_union_of_concrete_models(
    \App\Models\CovariantNonFinalCustomBuilderModel|\App\Models\NonFinalCustomBuilderModel $model,
): void {
    $_result = $model::with('x');
                                                                                                                                                                                                                               \Psalm\Testing\assertType('\\App\\Builders\\CovariantNonFinalCustomBuilder<\\App\\Models\\CovariantNonFinalCustomBuilderModel&static>|\\App\\Builders\\NonFinalCustomBuilder<\\App\\Models\\NonFinalCustomBuilderModel>', $_result);
}

/** `static::with()` inside a model method keeps working (issue #799 shape). */
function test_with_via_static_keyword_inside_model(): void
{
    $_model = new class extends \App\Models\CovariantNonFinalCustomBuilderModel {
        public function viaWith(): static
        {
            return static::with('x')->firstOrCreate(['id' => '1']);
        }
    };

    $_model->viaWith();
}

/** Template receivers on a model without a custom builder keep the stub's template-preserving return. */
function test_with_keeps_template_without_custom_builder(\App\Models\Customer $customer): void
{
    $_result = $customer::with('vehicles')->where('id', 1);
                                                                            \Psalm\Testing\assertType('Builder<\\App\\Models\\Customer>', $_result);
}

/**
 * A template-typed receiver must keep its template for query() too (issue #1685).
 *
 * @template T of \App\Models\CovariantNonFinalCustomBuilderModel
 * @param class-string<T> $class
 * @return Builder<T>
 */
function test_query_keeps_template_via_class_string(string $class): Builder
{
    return $class::query();
}

/**
 * @template T of \App\Models\CovariantNonFinalCustomBuilderModel
 * @param T $model
 * @return Builder<T>
 */
function test_new_query_keeps_template_via_instance(\App\Models\CovariantNonFinalCustomBuilderModel $model): Builder
{
    return $model->newQuery();
}

/** A literally named receiver still resolves to the custom builder. */
function test_query_and_new_query_on_concrete_receiver_keep_custom_builder(Vehicle $vehicle): void
{
    $_query = Vehicle::query();
                                                                    

    $_newQuery = $vehicle->newQuery(); \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_query);
                                                                        \Psalm\Testing\assertType('VehicleBuilder<Vehicle>', $_newQuery);
}

// -----------------------------------------------------------------------
// static $builder property pattern (all Laravel versions)
// Mechanic model sets protected static string $builder = MechanicBuilder::class.
// -----------------------------------------------------------------------

/** Mechanic::query() returns the custom builder via static $builder property. */
function test_static_builder_property_query(): void
{
    $_result = Mechanic::query();
                                                                        \Psalm\Testing\assertType('MechanicBuilder<Mechanic>', $_result);
}

/** Mechanic::newQuery() returns the custom builder via static $builder property. */
function test_static_builder_property_instance_new_query(Mechanic $mechanic): void
{
    $_result = $mechanic->newQuery();
                                                                        \Psalm\Testing\assertType('MechanicBuilder<Mechanic>', $_result);
}

/** Mechanic::newEloquentBuilder() returns the custom builder via static $builder property. */
function test_static_builder_property_instance_new_eloquent_builder(Mechanic $mechanic, QueryBuilder $query): void
{
    $_result = $mechanic->newEloquentBuilder($query);
                                                                        \Psalm\Testing\assertType('MechanicBuilder<Mechanic>', $_result);
}

/** Custom builder methods work via query() on static $builder model. */
function test_static_builder_property_custom_method(): void
{
    $_result = Mechanic::query()->whereCertified();
                                                                        \Psalm\Testing\assertType('MechanicBuilder<Mechanic>', $_result);
}

/** Custom builder methods work via static call on static $builder model. */
function test_static_builder_property_static_call(): void
{
    $_result = Mechanic::whereCertified();
                                                                        \Psalm\Testing\assertType('MechanicBuilder<Mechanic>', $_result);
}

/** Scope on static $builder property model via builder instance. */
function test_scope_on_static_builder_property_via_query(): void
{
    $_result = Mechanic::query()->experienced();
                                                                        \Psalm\Testing\assertType('MechanicBuilder<Mechanic>', $_result);
}

/** Negative test: nonexistent methods must still be reported. */
function test_nonexistent_method_on_custom_builder_model(): void
{
    $_result = WorkOrder::completelyFakeMethod(); // error: UndefinedMagicMethod "Magic method App\Models\WorkOrder::completelyfakemethod does not exist"
}

// -----------------------------------------------------------------------
// Custom builder without template parameters
// InvoiceBuilder extends Builder<Invoice> without declaring its own @template.
// Should return plain InvoiceBuilder (TNamedObject), not InvoiceBuilder<Invoice>
// (TGenericObject) which would trigger TooManyTemplateParams.
// -----------------------------------------------------------------------

/** Non-template builder: query() returns plain InvoiceBuilder. */
function test_non_template_builder_query(): void
{
    $_result = Invoice::query();
                                                             \Psalm\Testing\assertType('InvoiceBuilder', $_result);
}

/** Non-template builder: newQuery() returns plain InvoiceBuilder. */
function test_non_template_builder_instance_new_query(Invoice $invoice): void
{
    $_result = $invoice->newQuery();
                                                             \Psalm\Testing\assertType('InvoiceBuilder', $_result);
}

/** Non-template builder: newEloquentBuilder() returns plain InvoiceBuilder. */
function test_non_template_builder_instance_new_eloquent_builder(Invoice $invoice, QueryBuilder $query): void
{
    $_result = $invoice->newEloquentBuilder($query);
                                                             \Psalm\Testing\assertType('InvoiceBuilder', $_result);
}

/** Non-template builder: custom method still works. */
function test_non_template_builder_custom_method(): void
{
    $_result = Invoice::query()->wherePaid();
                                                             \Psalm\Testing\assertType('InvoiceBuilder', $_result);
}

/** Non-template builder: custom method via static call. */
function test_non_template_builder_static_call(): void
{
    $_result = Invoice::wherePaid();
                                                             \Psalm\Testing\assertType('InvoiceBuilder', $_result);
}

/** Non-template builder: base Builder method via static call preserves plain InvoiceBuilder. */
function test_non_template_builder_base_static_call(): void
{
    $_result = Invoice::where('status', 'paid');
                                                             \Psalm\Testing\assertType('InvoiceBuilder', $_result);
}

/** Non-template builder: base Builder method via instance call preserves plain InvoiceBuilder. */
function test_non_template_builder_base_instance_call(): void
{
    $_result = (new Invoice())->where('status', 'paid');
                                                             \Psalm\Testing\assertType('InvoiceBuilder', $_result);
}

/** Non-template builder: model-level @method returning the custom builder is also a builder macro. */
function test_model_level_custom_builder_macro_static_call(): void
{
    $_result = BuilderMacroModel::activeOnly();
                                                                       \Psalm\Testing\assertType('BuilderMacroModelBuilder', $_result);
}

/** Model-level @method returning a custom builder preserves static-side SoftDeletes wiring. */
function test_model_level_custom_builder_soft_deletes_static_call(): void
{
    $_result = BuilderMacroModel::onlyTrashed();
                                                                       \Psalm\Testing\assertType('BuilderMacroModelBuilder', $_result);
}

/** Model-level @method returning a custom builder is also a builder macro. */
function test_model_level_custom_builder_macro_instance_call(BuilderMacroModelBuilder $query): void
{
    $_result = $query->activeOnly();
                                                                       \Psalm\Testing\assertType('BuilderMacroModelBuilder', $_result);
}

/** Non-template builder: base Builder method chain must keep model-level trait macros. */
function test_model_level_custom_builder_macro_after_base_builder_method(BuilderMacroModelBuilder $query): void
{
    $_result = $query->where('deleted_at', '<', '2024-01-01')->onlyTrashed();
                                                                       \Psalm\Testing\assertType('BuilderMacroModelBuilder', $_result);
}

/** Negative: unrelated model-level @method returns are not registered as builder macros. */
function test_unrelated_model_level_method_is_not_registered_on_custom_builder(BuilderMacroModelBuilder $query): void
{
    $_result = $query->unrelatedMacro(); // error: UndefinedMagicMethod "Magic method App\Builders\BuilderMacroModelBuilder::unrelatedmacro does not exist"
}

/**
 * Non-template builder: terminal get() returns base Collection, not InvoiceCollection.
 *
 * CustomCollectionHandler relies on Builder<TModel> template params to identify the model.
 * A non-template builder (plain TNamedObject) doesn't carry template params, so collection
 * narrowing through the builder path doesn't apply. Use Model::all() for custom collection.
 */
function test_non_template_builder_terminal_get(): void
{
    $_result = Invoice::query()->get();
                                                                       \Psalm\Testing\assertType('Collection<int, Invoice>', $_result);
}

/** Non-template builder: first() preserves model type. */
function test_non_template_builder_terminal_first(): void
{
    $_result = Invoice::query()->first();
                                                           \Psalm\Testing\assertType('Invoice|null', $_result);
}

/** Non-template collection: Model::all() returns plain InvoiceCollection. */
function test_non_template_collection_all(): void
{
    $_result = Invoice::all();
                                                                \Psalm\Testing\assertType('InvoiceCollection', $_result);
}
?>
