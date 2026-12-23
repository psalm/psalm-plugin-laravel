<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\DirectScopeModel;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Static calls to Query\Builder methods via Model::__callStatic should resolve
 * without UndefinedMagicMethod. These methods live on Query\Builder and are
 * forwarded through Eloquent\Builder at runtime via __call -> forwardCallTo.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/498
 */

/** Query\Builder method forwarded through double mixin: Model -> Builder -> Query\Builder. */
function test_static_whereIn(): void
{
    $_result = Customer::whereIn('id', [1, 2, 3]);
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

function test_static_orderBy(): void
{
    $_result = Customer::orderBy('name');
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Chaining: forwarded method -> Eloquent\Builder method -> terminal. */
function test_static_whereIn_chain_to_get(): void
{
    $_result = Customer::whereIn('id', [1, 2, 3])->get();
                                                                        \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
}

/** Chaining two forwarded Query\Builder methods. */
function test_static_chain_forwarded_methods(): void
{
    $_result = Customer::whereIn('id', [1, 2, 3])->orderBy('name')->get();
                                                                        \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
}

/** Regression: Customer::where() must still work (declared on Eloquent\Builder stub). */
/** @return Builder<Customer> */
function test_static_where(): Builder
{
    return Customer::where('active', true);
}

/** Regression: Customer::query() must still work. */
function test_static_query(): void
{
    $_result = Customer::query();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Legacy scope called statically: scopeActive -> Customer::active(). */
function test_static_legacy_scope(): void
{
    $_result = Customer::active();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/**
 * Modern #[Scope] attribute: calling via the builder instance returns Builder<Customer>.
 *
 * BuilderScopeHandler recovers the model from the LHS Builder type and hands the
 * scope's params (minus $query) to the params provider, so Psalm routes through
 * Builder::__call without crashing in checkMethodArgs.
 * See InstanceScopeCallTest.phpt for the dedicated coverage.
 *
 * Calling Customer::verified() statically triggers InvalidStaticInvocation because
 * it's a real instance method — see test_public_scope_attribute_static_is_invalid below.
 */
/** @return Builder<Customer> */
function test_scope_attribute_via_builder(): Builder
{
    return Customer::query()->verified();
}

/**
 * TRUE positive: a PUBLIC #[Scope] method called statically. PHP raises
 * `Error: Non-static method ... cannot be called statically` for an ACCESSIBLE non-static
 * method BEFORE __callStatic is consulted, so Customer::verified() is a runtime fatal, not a
 * forwarded scope call. InvalidStaticInvocation is correct — suppressing it would hide the
 * crash. (Contrast the protected #[Scope] static call below, where __callStatic IS reached and
 * Psalm models the forward.)
 */
function test_public_scope_attribute_static_is_invalid(): void
{
    $_result = Customer::verified(); // error: AssignmentToVoid "Cannot assign $_result to type void", InvalidStaticInvocation "Method App\Models\Customer::verified is not static, but is called statically", TooFewArguments "Too few arguments for App\Models\Customer::verified - expecting query to be passed"
}

/**
 * A PROTECTED #[Scope] method called statically is runtime-valid: PHP's static-call rule is
 * accessibility-gated, so the inaccessible method routes to __callStatic, which Laravel
 * implements as static::query()->scope(). Psalm 7.2 models that forward once the plugin's
 * per-model visibility provider (ModelMethodHandler::isMethodVisible) leaves a method declared
 * protected to Psalm, so no InvalidStaticInvocation and no InaccessibleMethod.
 */
function test_protected_scope_attribute_static_is_forwarded(): void
{
    $_result = DirectScopeModel::active();
                                                                        \Psalm\Testing\assertType('Builder<DirectScopeModel>', $_result);
}

// -----------------------------------------------------------------------
// SoftDeletes on standard builder (no custom builder).
// Regression: Customer uses SoftDeletes with base Builder — trait @method static
// must continue to resolve via Psalm's native pseudo_static_methods.
// See https://github.com/psalm/psalm-plugin-laravel/issues/631
// -----------------------------------------------------------------------

/** SoftDeletes withTrashed on standard builder returns Builder<Customer>. */
function test_soft_deletes_with_trashed_standard_builder(): void
{
    $_result = Customer::withTrashed();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** SoftDeletes onlyTrashed on standard builder returns Builder<Customer>. */
function test_soft_deletes_only_trashed_standard_builder(): void
{
    $_result = Customer::onlyTrashed();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

// -----------------------------------------------------------------------
// SoftDeletes on base Builder instances (issue #635).
// Customer uses SoftDeletes with base Builder — trait @method static methods
// must also resolve when called on Builder instances (e.g., Customer::query()->withTrashed()).
// At runtime, SoftDeletingScope::extend() registers these as Builder macros.
// See https://github.com/psalm/psalm-plugin-laravel/issues/635
// -----------------------------------------------------------------------

/** SoftDeletes withTrashed on base Builder instance returns Builder<Customer>. */
function test_soft_deletes_with_trashed_via_query(): void
{
    $_result = Customer::query()->withTrashed();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** SoftDeletes onlyTrashed on base Builder instance returns Builder<Customer>. */
function test_soft_deletes_only_trashed_via_query(): void
{
    $_result = Customer::query()->onlyTrashed();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** SoftDeletes withoutTrashed on base Builder instance returns Builder<Customer>. */
function test_soft_deletes_without_trashed_via_query(): void
{
    $_result = Customer::query()->withoutTrashed();
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/** Chaining: withTrashed -> where -> get returns the correct collection type. */
function test_soft_deletes_with_trashed_chain_to_get(): void
{
    $_result = Customer::query()->withTrashed()->where('active', true)->get();
                                                                        \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
}

/** withTrashed accepts the optional bool argument without TooManyArguments. */
function test_soft_deletes_with_trashed_bool_arg(): void
{
    $_result = Customer::query()->withTrashed(false);
                                                                \Psalm\Testing\assertType('Builder<Customer>', $_result);
}

/**
 * Negative test: model without SoftDeletes must NOT resolve withTrashed on its builder.
 *
 * isTraitBuilderMethod guards against false positives by checking the specific model's
 * pseudo_static_methods — Vehicle has no SoftDeletes, so withTrashed remains unresolved
 * even though Customer's registration has populated $baseBuilderTraitMethods.
 */
/** @return Builder<Vehicle> */
function test_non_soft_deletes_query_with_trashed(): Builder
{
    return Vehicle::query()->withTrashed(); // error: MixedReturnStatement "Could not infer a return type", UndefinedMagicMethod "Magic method App\Builders\VehicleBuilder::withtrashed does not exist"
}

/** Negative test: non-existent methods must still be reported. */
function test_nonexistent_method(): void
{
    $_result = Customer::completelyFakeMethod(); // error: UndefinedMagicMethod "Magic method App\Models\Customer::completelyfakemethod does not exist"
}
?>
