--FILE--
<?php declare(strict_types=1);

use App\Builders\InvoiceDeepBuilder;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * `Builder::value()`, `valueOrFail()` and `soleValue()` read `$model->{$column}` of the fetched model.
 */

function test_builder(): void
{
    $_value = Customer::query()->where('active', true)->value('id');
    /** @psalm-check-type-exact $_value = string|null */

    $_valueOrFail = Customer::query()->valueOrFail(column: 'id');
    /** @psalm-check-type-exact $_valueOrFail = string */

    $_soleValue = Customer::query()->soleValue('id');
    /** @psalm-check-type-exact $_soleValue = string */
}

function test_static_model_call(): void
{
    $_value = Customer::value('id');
    /** @psalm-check-type-exact $_value = string|null */

    $_valueOrFail = Customer::valueOrFail('id');
    /** @psalm-check-type-exact $_valueOrFail = string */

    $_soleValue = Customer::soleValue('id');
    /** @psalm-check-type-exact $_soleValue = string */
}

/** @param BelongsTo<Customer, Vehicle> $belongsTo */
function test_relation(Customer $customer, BelongsTo $belongsTo): void
{
    $_hasMany = $customer->vehicles()->value('make');
    /** @psalm-check-type-exact $_hasMany = string|null */

    $_hasOne = $customer->primaryVehicle()->soleValue('make');
    /** @psalm-check-type-exact $_hasOne = string */

    $_belongsTo = $belongsTo->valueOrFail('id');
    /** @psalm-check-type-exact $_belongsTo = string */
}

function test_custom_builder(InvoiceDeepBuilder $builder): void
{
    $_attributeBuilder = Invoice::query()->valueOrFail('invoice_number');
    /** @psalm-check-type-exact $_attributeBuilder = string */

    $_deepBuilder = $builder->valueOrFail('invoice_number');
    /** @psalm-check-type-exact $_deepBuilder = string */
}

function test_property_and_accessor_types(): void
{
    $_property = Customer::query()->valueOrFail('email_verified_at');
    /** @psalm-check-type-exact $_property = \Carbon\CarbonInterface|null */

    $_accessor = Customer::query()->valueOrFail('first_name');
    /** @psalm-check-type-exact $_accessor = string */

    $_legacyAccessor = Customer::query()->valueOrFail('first_name_using_legacy_accessor');
    /** @psalm-check-type-exact $_legacyAccessor = non-empty-string */
}

/**
 * A builder whose model is not its first template.
 *
 * @template TOther
 * @template TModel of Model
 * @extends Builder<TModel>
 */
final class ReorderedTemplateBuilder extends Builder {}

/**
 * @param ReorderedTemplateBuilder<Vehicle, Customer> $builder
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2505
 */
function test_reordered_builder_templates(ReorderedTemplateBuilder $builder): void
{
    $_value = $builder->valueOrFail('id');
    /** @psalm-check-type-exact $_value = string */

    $_pluck = $builder->pluck('id');
    /** @psalm-check-type-exact $_pluck = Collection<int, string> */
}

/**
 * A union of models names no single one.
 *
 * @param Builder<Customer|Vehicle> $builder
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2505
 */
function test_model_union_declines(Builder $builder): void
{
    $_value = $builder->value('id');
    /** @psalm-check-type-exact $_value = mixed */

    $_pluck = $builder->pluck('id');
    /** @psalm-check-type-exact $_pluck = Collection<array-key, mixed> */
}

/**
 * @template T of Customer
 * @param Builder<T> $builder
 */
function test_template_model_declines(Builder $builder): void
{
    $_value = $builder->value('id');
    /** @psalm-check-type-exact $_value = mixed */
}

function test_columns_that_are_not_an_attribute_name_decline(string $column): void
{
    $_dynamic = Customer::query()->value($column);
    /** @psalm-check-type-exact $_dynamic = mixed */

    $_expression = Customer::query()->value(DB::raw('count(*)'));
    /** @psalm-check-type-exact $_expression = mixed */

    $_unknown = Customer::query()->value('unknown_column');
    /** @psalm-check-type-exact $_unknown = mixed */

    $_qualified = Customer::query()->value('vehicles.id');
    /** @psalm-check-type-exact $_qualified = mixed */

    $_aliased = Customer::query()->value('id as customer_id');
    /** @psalm-check-type-exact $_aliased = mixed */
}

/**
 * The query keeps the columns it already selects, so the requested one can be missing.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2594
 */
function test_selected_columns_decline(Customer $customer): void
{
    $_valueOrFail = Customer::query()->select('email')->where('active', true)->valueOrFail('id');
    /** @psalm-check-type-exact $_valueOrFail = mixed */

    $_soleValue = Customer::select('email')->soleValue('id');
    /** @psalm-check-type-exact $_soleValue = mixed */

    $_value = Customer::query()->selectRaw('count(*) as id')->value('id');
    /** @psalm-check-type-exact $_value = mixed */

    $_addSelect = Customer::query()->addSelect('email')->valueOrFail('id');
    /** @psalm-check-type-exact $_addSelect = mixed */

    $_relation = $customer->vehicles()->select('id')->valueOrFail('make');
    /** @psalm-check-type-exact $_relation = mixed */

    $_subquery = Customer::query()->whereIn('id', Vehicle::query()->select('id'))->valueOrFail('id');
    /** @psalm-check-type-exact $_subquery = string */
}

function test_query_builder_stays_mixed(): void
{
    $_table = DB::table('customers')->value('id');
    /** @psalm-check-type-exact $_table = mixed */

    $_base = Customer::query()->toBase()->value('id');
    /** @psalm-check-type-exact $_base = mixed */
}
?>
--EXPECTF--
