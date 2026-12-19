--FILE--
<?php declare(strict_types=1);

use App\Builders\FixedModelGenericBuilder;
use App\Builders\InvoiceBuilder;
use App\Builders\InvoiceDeepBuilder;
use App\Builders\ReorderedChildBuilder;
use App\Builders\ReorderedTemplateBuilder;
use App\Builders\SubVehicleBuilder;
use App\Builders\VehicleBuilder;
use App\Models\AbstractValueOverridingModel;
use App\Models\DescendantBuilderBase;
use App\Models\DescendantBuilderChild;
use App\Models\FirstOverridingModel;
use App\Models\SoleOverridingModel;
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

// --- A generic builder is read through its own templates, not by slot ---

/** @param ReorderedTemplateBuilder<ValueOverridingModel, Customer> $builder */
function test_value_on_builder_with_the_model_in_a_later_template_slot(ReorderedTemplateBuilder $builder): void
{
    // TModel is the second template: Customer (`id: string`), never slot 0's ValueOverridingModel (`id: int`)
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = string */
}

/** @param FixedModelGenericBuilder<ValueOverridingModel> $builder */
function test_value_on_generic_builder_with_a_fixed_model(FixedModelGenericBuilder $builder): void
{
    // `@extends Builder<Customer>`: the own template argument is not the model
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = string */
}

// --- Two generic levels: the model template is reached through the intermediate ancestor ---

/** @param SubVehicleBuilder<Vehicle> $builder */
function test_value_on_two_level_generic_chain(SubVehicleBuilder $builder): void
{
    $_value = $builder->valueOrFail('make');
    /** @psalm-check-type-exact $_value = string */
}

/** @param ReorderedChildBuilder<ValueOverridingModel, Customer> $builder */
function test_value_on_two_level_chain_with_the_model_in_a_later_slot(ReorderedChildBuilder $builder): void
{
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = string */
}

// --- The methods value() reads the model through ---

function test_override_of_the_delegated_first_declines(): void
{
    $_value = FirstOverridingModel::query()->value('label');
    /** @psalm-check-type-exact $_value = mixed */

    $_valueOrFail = FirstOverridingModel::valueOrFail('label');
    /** @psalm-check-type-exact $_valueOrFail = mixed */

    $_sole = FirstOverridingModel::query()->soleValue('label');
    /** @psalm-check-type-exact $_sole = string */
}

function test_override_of_the_delegated_sole_declines(): void
{
    $_sole = SoleOverridingModel::soleValue('label');
    /** @psalm-check-type-exact $_sole = mixed */

    $_value = SoleOverridingModel::query()->value('label');
    /** @psalm-check-type-exact $_value = string|null */
}

// --- A receiver model may be a subclass at runtime ---

/**
 * The subclass only has to be known to Psalm (a project scan finds it, here this parameter does).
 *
 * @param Builder<DescendantBuilderBase> $builder
 */
function test_value_declines_when_a_subclass_builder_overrides(Builder $builder, ?DescendantBuilderChild $_child = null): void
{
    $_value = $builder->value('label');
    /** @psalm-check-type-exact $_value = mixed */
}

/**
 * @template T of DescendantBuilderBase
 * @param class-string<T> $class
 */
function test_value_declines_on_a_class_string_receiver(string $class): void
{
    $_value = $class::value('label');
    /** @psalm-check-type-exact $_value = mixed */
}

/** @param Builder<Customer&\Stringable> $builder */
function test_value_declines_on_an_intersection_model(Builder $builder): void
{
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = mixed */
}

// --- An abstract base model: the plugin registers no custom builder for it, the attribute still applies ---

function test_value_declines_on_abstract_base_with_overriding_attribute_builder(): void
{
    $_value = AbstractValueOverridingModel::query()->value('label');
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
