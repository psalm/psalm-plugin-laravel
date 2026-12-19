--FILE--
<?php declare(strict_types=1);

use App\Builders\InvoiceBuilder;
use App\Builders\InvoiceDeepBuilder;
use App\Builders\VehicleBuilder;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\ValueOverridingModel;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;

/**
 * value()/valueOrFail()/soleValue() on custom builders: a non-generic builder binds its model from its own
 * `@extends Builder<Model>`, and a builder that overrides the method keeps its own type.
 */

function test_value_on_non_generic_custom_builder(): void
{
    $_value = Invoice::query()->value('invoice_number');
    /** @psalm-check-type-exact $_value = string|null */

    $_valueOrFail = Invoice::query()->valueOrFail('invoice_number');
    /** @psalm-check-type-exact $_valueOrFail = string */

    $_soleValue = Invoice::query()->soleValue('invoice_number');
    /** @psalm-check-type-exact $_soleValue = string */
}

function test_value_on_model_static_with_custom_builder(): void
{
    $_value = Invoice::value('invoice_number');
    /** @psalm-check-type-exact $_value = string|null */
}

function test_value_on_deep_custom_builder_chain(InvoiceDeepBuilder $builder): void
{
    $_value = $builder->valueOrFail('invoice_number');
    /** @psalm-check-type-exact $_value = string */
}

/** @param VehicleBuilder<Vehicle> $builder */
function test_value_on_generic_custom_builder(VehicleBuilder $builder): void
{
    $_value = $builder->value('make');
    /** @psalm-check-type-exact $_value = string|null */
}

/**
 * @template TModel of \Illuminate\Database\Eloquent\Model
 * @param VehicleBuilder<TModel> $builder
 */
function test_value_on_unsubstituted_generic_custom_builder_declines(VehicleBuilder $builder): void
{
    $_value = $builder->value('id');
    /** @psalm-check-type-exact $_value = mixed */
}

// --- Unions with a non-generic custom builder leg ---

/** @param InvoiceBuilder|Builder<Invoice> $builder */
function test_value_on_union_over_the_same_model(InvoiceBuilder|Builder $builder): void
{
    $_value = $builder->valueOrFail('invoice_number');
    /** @psalm-check-type-exact $_value = string */
}

/**
 * Each leg resolves its own model: the custom builder leg is Invoice (`status: string`), never the
 * `ValueOverridingModel` of the other leg (`status: int`).
 *
 * @param InvoiceBuilder|Builder<ValueOverridingModel> $builder
 */
function test_value_on_union_of_different_models(InvoiceBuilder|Builder $builder): void
{
    $_value = $builder->valueOrFail('status');
    /** @psalm-check-type-exact $_value = int|string */
}

/** @param InvoiceBuilder|Builder<Customer> $builder */
function test_value_on_union_where_one_leg_is_unknown_declines(InvoiceBuilder|Builder $builder): void
{
    $_value = $builder->valueOrFail('invoice_number');
    /** @psalm-check-type-exact $_value = mixed */
}

// --- A custom builder that overrides value() ---

function test_overriding_builder_keeps_its_own_instance_type(): void
{
    $_value = ValueOverridingModel::query()->value('label');
    /** @psalm-check-type-exact $_value = int */
}

function test_overriding_builder_declines_on_model_static_call(): void
{
    // `Model::value()` reaches Builder::value() through `@mixin Builder<static>`, skipping the override
    $_value = ValueOverridingModel::value('label');
    /** @psalm-check-type-exact $_value = mixed */
}

function test_methods_the_builder_does_not_override_still_narrow(): void
{
    $_instance = ValueOverridingModel::query()->valueOrFail('label');
    /** @psalm-check-type-exact $_instance = string */

    $_static = ValueOverridingModel::valueOrFail('label');
    /** @psalm-check-type-exact $_static = string */
}
?>
--EXPECTF--
