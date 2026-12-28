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
use function Psalm\Testing\assertType;

/**
 * `Builder::value()`, `valueOrFail()` and `soleValue()` read `$model->{$column}` of the fetched model.
 */

function test_builder(): void
{
    $_value = Customer::query()->where('active', true)->value('id');

    $_valueOrFail = Customer::query()->valueOrFail(column: 'id');
    assertType('string|null', $_value);

    $_soleValue = Customer::query()->soleValue('id');
    assertType('string', $_valueOrFail);
    assertType('string', $_soleValue);
}

function test_static_model_call(): void
{
    $_value = Customer::value('id');

    $_valueOrFail = Customer::valueOrFail('id');
    assertType('string|null', $_value);

    $_soleValue = Customer::soleValue('id');
    assertType('string', $_valueOrFail);
    assertType('string', $_soleValue);
}

/** @param BelongsTo<Customer, Vehicle> $belongsTo */
function test_relation(Customer $customer, BelongsTo $belongsTo): void
{
    $_hasMany = $customer->vehicles()->value('make');

    $_hasOne = $customer->primaryVehicle()->soleValue('make');
    assertType('string|null', $_hasMany);

    $_belongsTo = $belongsTo->valueOrFail('id');
    assertType('string', $_hasOne);
    assertType('string', $_belongsTo);
}

function test_custom_builder(InvoiceDeepBuilder $builder): void
{
    $_attributeBuilder = Invoice::query()->valueOrFail('invoice_number');

    $_deepBuilder = $builder->valueOrFail('invoice_number');
    assertType('string', $_attributeBuilder);
    assertType('string', $_deepBuilder);
}

function test_property_and_accessor_types(): void
{
    $_property = Customer::query()->valueOrFail('email_verified_at');

    $_accessor = Customer::query()->valueOrFail('first_name');
    assertType('\\Carbon\\CarbonInterface|null', $_property);

    $_legacyAccessor = Customer::query()->valueOrFail('first_name_using_legacy_accessor');
    assertType('string', $_accessor);
    assertType('non-empty-string', $_legacyAccessor);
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

    $_pluck = $builder->pluck('id');
    assertType('string', $_value);
    assertType('Collection<int, string>', $_pluck);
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

    $_pluck = $builder->pluck('id');
    assertType('mixed', $_value);
    assertType('Collection<array-key, mixed>', $_pluck);
}

/**
 * @template T of Customer
 * @param Builder<T> $builder
 */
function test_template_model_declines(Builder $builder): void
{
    $_value = $builder->value('id');
    assertType('mixed', $_value);
}

function test_columns_that_are_not_an_attribute_name_decline(string $column): void
{
    $_dynamic = Customer::query()->value($column);

    $_expression = Customer::query()->value(DB::raw('count(*)'));
    assertType('mixed', $_dynamic);

    $_unknown = Customer::query()->value('unknown_column');
    assertType('mixed', $_expression);

    $_qualified = Customer::query()->value('vehicles.id');
    assertType('mixed', $_unknown);

    $_aliased = Customer::query()->value('id as customer_id');
    assertType('mixed', $_qualified);
    assertType('mixed', $_aliased);
}

/**
 * The query keeps the columns it already selects, so the requested one can be missing.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2594
 */
function test_selected_columns_decline(Customer $customer): void
{
    $_valueOrFail = Customer::query()->select('email')->where('active', true)->valueOrFail('id');

    $_soleValue = Customer::select('email')->soleValue('id');
    assertType('mixed', $_valueOrFail);

    $_value = Customer::query()->selectRaw('count(*) as id')->value('id');
    assertType('mixed', $_soleValue);

    $_addSelect = Customer::query()->addSelect('email')->valueOrFail('id');
    assertType('mixed', $_value);

    $_relation = $customer->vehicles()->select('id')->valueOrFail('make');
    assertType('mixed', $_addSelect);

    $_subquery = Customer::query()->whereIn('id', Vehicle::query()->select('id'))->valueOrFail('id');
    assertType('mixed', $_relation);
    assertType('string', $_subquery);
}

function test_query_builder_stays_mixed(): void
{
    $_table = DB::table('customers')->value('id');

    $_base = Customer::query()->toBase()->value('id');
    assertType('mixed', $_table);
    assertType('mixed', $_base);
}
?>
