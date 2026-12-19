--FILE--
<?php declare(strict_types=1);

use App\Models\AliasedTableModel;
use App\Models\Customer;
use App\Models\GenericReferenceModel;
use App\Models\Invoice;
use App\Models\Mechanic;
use App\Models\NativePropertyModel;
use App\Models\Supplier;
use App\Models\ScopedAccessorChild;
use App\Models\ValueOverridingModel;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

/**
 * Builder::value(), valueOrFail() and soleValue() read the column through the model
 * (`$result->{$column}`), so they return the type of the model attribute read.
 */

// --- Builder receiver ---

function test_value_on_builder(): void
{
    $_value = Customer::query()->value('id');
    /** @psalm-check-type-exact $_value = string|null */

    $_valueOrFail = Customer::query()->valueOrFail('id');
    /** @psalm-check-type-exact $_valueOrFail = string */

    $_soleValue = Customer::query()->soleValue('id');
    /** @psalm-check-type-exact $_soleValue = string */
}

function test_value_after_chain(): void
{
    $_value = Customer::query()->where('active', true)->value('id');
    /** @psalm-check-type-exact $_value = string|null */
}

function test_value_named_column_argument(): void
{
    $_value = Customer::query()->value(column: 'id');
    /** @psalm-check-type-exact $_value = string|null */
}

// --- Static call on the model (Model::__callStatic -> Builder) ---

function test_value_on_model_static(): void
{
    $_value = Customer::value('id');
    /** @psalm-check-type-exact $_value = string|null */

    $_valueOrFail = Customer::valueOrFail('id');
    /** @psalm-check-type-exact $_valueOrFail = string */

    $_soleValue = Customer::soleValue('id');
    /** @psalm-check-type-exact $_soleValue = string */
}

// --- Relation receivers ---

function test_value_on_has_many(Customer $customer): void
{
    $_value = $customer->vehicles()->value('make');
    /** @psalm-check-type-exact $_value = string|null */

    $_valueOrFail = $customer->vehicles()->valueOrFail('make');
    /** @psalm-check-type-exact $_valueOrFail = string */

    $_soleValue = $customer->vehicles()->soleValue('model');
    /** @psalm-check-type-exact $_soleValue = string */
}

function test_value_on_has_one(Customer $customer): void
{
    $_value = $customer->primaryVehicle()->value('make');
    /** @psalm-check-type-exact $_value = string|null */
}

/** @param BelongsTo<Customer, Vehicle> $belongsTo */
function test_value_on_belongs_to(BelongsTo $belongsTo): void
{
    $_value = $belongsTo->value('id');
    /** @psalm-check-type-exact $_value = string|null */
}

/** @param BelongsToMany<Vehicle, Customer> $belongsToMany */
function test_value_on_belongs_to_many_with_annotated_related_model(BelongsToMany $belongsToMany): void
{
    $_value = $belongsToMany->value('make');
    /** @psalm-check-type-exact $_value = string|null */

    $_sole = $belongsToMany->soleValue('model');
    /** @psalm-check-type-exact $_sole = string */
}

/** @param MorphTo<Customer|ValueOverridingModel, Invoice> $morphTo */
function test_value_on_morph_to_union_combines_the_models(MorphTo $morphTo): void
{
    // Customer `id: string`, ValueOverridingModel `id: int`
    $_value = $morphTo->valueOrFail('id');
    /** @psalm-check-type-exact $_value = int|string */
}

function test_value_on_belongs_to_many(Mechanic $mechanic): void
{
    // MechanicSpecialization declares no @property: the column is unknown, so the stub's mixed stays
    $_value = $mechanic->specializations()->value('name');
    /** @psalm-check-type-exact $_value = mixed */
}

function test_value_on_morph_to_declines_when_one_model_cannot_resolve(Invoice $invoice): void
{
    // MorphTo<Customer|Supplier>: Supplier has no `id` property, so the whole call declines
    $_value = $invoice->billable()->value('id');
    /** @psalm-check-type-exact $_value = mixed */
}

// --- Type of the attribute read: pairs with the `$model->column` type ---

function test_value_equals_property_read_for_annotated_property(Customer $customer): void
{
    $_read = $customer->email_verified_at;
    /** @psalm-check-type-exact $_read = \Carbon\CarbonInterface|null */

    $_value = Customer::query()->valueOrFail('email_verified_at');
    /** @psalm-check-type-exact $_value = \Carbon\CarbonInterface|null */

    $_nullable = Customer::query()->value('email_verified_at');
    /** @psalm-check-type-exact $_nullable = \Carbon\CarbonInterface|null */
}

function test_value_equals_property_read_for_accessor(Customer $customer): void
{
    $_read = $customer->first_name;
    /** @psalm-check-type-exact $_read = string */

    $_value = Customer::query()->valueOrFail('first_name');
    /** @psalm-check-type-exact $_value = string */

    $_legacyRead = $customer->first_name_using_legacy_accessor;
    /** @psalm-check-type-exact $_legacyRead = non-empty-string */

    $_legacy = Customer::query()->valueOrFail('first_name_using_legacy_accessor');
    /** @psalm-check-type-exact $_legacy = non-empty-string */
}

function test_value_accessor_returning_static_is_the_model(ValueOverridingModel $model): void
{
    $_read = $model->parent;
    /** @psalm-check-type-exact $_read = ValueOverridingModel */

    $_sole = ValueOverridingModel::query()->soleValue('parent');
    /** @psalm-check-type-exact $_sole = ValueOverridingModel */
}

// --- Accessor types are read in the scope that declares them ---

function test_trait_accessor_returning_self_is_the_class_using_the_trait(): void
{
    // the property fetch types `$child->origin` as the queried subclass, which `new self()` never is
    $_value = ScopedAccessorChild::query()->valueOrFail('origin');
    /** @psalm-check-type-exact $_value = mixed */
}

function test_trait_accessor_returning_parent_is_the_parent_of_the_class_using_the_trait(): void
{
    $_value = ScopedAccessorChild::query()->valueOrFail('ancestor');
    /** @psalm-check-type-exact $_value = App\Models\ScopedAccessorBase */
}

/** @param Builder<GenericReferenceModel<Customer>> $builder */
function test_accessor_with_a_template_class_string_declines(Builder $builder): void
{
    $_value = $builder->valueOrFail('reference');
    /** @psalm-check-type-exact $_value = mixed */
}

function test_accessor_with_a_nested_template_declines(): void
{
    $_value = ScopedAccessorChild::query()->valueOrFail('items');
    /** @psalm-check-type-exact $_value = mixed */
}

function test_aliased_column_declines(): void
{
    // `aliased_models as src.label` hydrates the key `src.label`, which Laravel does not read as `label`
    $_alias = AliasedTableModel::query()->valueOrFail('aliased_models as src.label');
    /** @psalm-check-type-exact $_alias = mixed */
}

// --- Table-qualified column ---

function test_value_with_own_table_prefix(): void
{
    $_value = Customer::query()->value('customers.id');
    /** @psalm-check-type-exact $_value = string|null */

    $_valueOrFail = Customer::query()->valueOrFail('customers.id');
    /** @psalm-check-type-exact $_valueOrFail = string */
}

function test_value_with_foreign_table_prefix_declines(): void
{
    // Laravel reads `$result->id` of the Customer, but the SQL selects another table's column: not proven
    $_value = Customer::query()->value('vehicles.id');
    /** @psalm-check-type-exact $_value = mixed */
}

// --- Declines ---

function test_value_with_dynamic_column_declines(string $column): void
{
    $_value = Customer::query()->value($column);
    /** @psalm-check-type-exact $_value = mixed */
}

function test_value_with_expression_declines(): void
{
    $_value = Customer::query()->value(DB::raw('count(*)'));
    /** @psalm-check-type-exact $_value = mixed */
}

function test_value_with_native_public_property_name_declines(): void
{
    // `$result->exists` is Model::$exists and `$result->tag` the declared public property, though both also
    // have an `@property` attribute source
    $_exists = NativePropertyModel::query()->value('exists');
    /** @psalm-check-type-exact $_exists = mixed */

    $_tag = NativePropertyModel::query()->value('tag');
    /** @psalm-check-type-exact $_tag = mixed */
}

function test_value_with_protected_property_name_reads_the_attribute(): void
{
    // a protected property is out of scope for the builder, so `__get()` serves the attribute
    $_secret = NativePropertyModel::query()->value('secret');
    /** @psalm-check-type-exact $_secret = string|null */
}

function test_value_with_unknown_column_declines(): void
{
    $_value = Customer::query()->value('unknown_column');
    /** @psalm-check-type-exact $_value = mixed */
}

function test_value_with_alias_declines(): void
{
    $_value = Customer::query()->value('id as customer_id');
    /** @psalm-check-type-exact $_value = mixed */
}

/**
 * @template T of Customer
 * @param Builder<T> $builder
 */
function test_value_on_template_builder_declines(Builder $builder): void
{
    $_value = $builder->value('id');
    /** @psalm-check-type-exact $_value = mixed */
}

// --- Unions of models ---

/** @param Builder<Customer|ValueOverridingModel> $builder */
function test_value_on_union_model_template(Builder $builder): void
{
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = int|string */
}

/** @param Builder<Customer>|Builder<ValueOverridingModel> $builder */
function test_value_on_union_of_builders(Builder $builder): void
{
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = int|string */
}

/** @param Builder<Customer|Vehicle> $builder */
function test_value_on_union_with_unresolvable_model_declines(Builder $builder): void
{
    // Vehicle has no `id` property
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = mixed */
}

// --- No model: the base query builder stays mixed ---

function test_query_builder_value_stays_mixed(): void
{
    $_table = DB::table('customers')->value('id');
    /** @psalm-check-type-exact $_table = mixed */

    $_base = Customer::query()->toBase()->value('id');
    /** @psalm-check-type-exact $_base = mixed */
}
?>
--EXPECTF--
