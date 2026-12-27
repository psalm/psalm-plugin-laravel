--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1813
 *
 * A literal `relation as alias` in any loader makes `$model->alias` readable anywhere, typed as the
 * unproven aggregate of that relation. All type tests share one Psalm run, so aliases are unique here.
 */

function test_declares_aliases(Shop $shop): void
{
    Shop::withCount(['workOrders as tally_1813'])
        ->withMax('workOrders as dearest_1813', 'price')
        ->withAvg('workOrders as rating_1813', 'rating')
        ->get();
    $shop->loadExists('workOrders as has_orders_1813');
    $shop->loadSum('workOrders as sum_1813', 'amount');
    Shop::query()->first()?->loadMin('workOrders as cheapest_1813', 'price');
    // A raw column names no attribute, so the explicit alias is all that is needed.
    Shop::query()->withSum(['workOrders as typed_1813' => fn(Builder $query): Builder => $query], DB::raw('CHAR_LENGTH(notes)'))->get();
}

function test_alias_of_a_raw_column_sum(Shop $shop): float|int|string|null
{
    /** @psalm-check-type-exact $typed = float|int|numeric-string|null */
    $typed = $shop->typed_1813;

    return $typed;
}

function test_declared_property_wins_over_an_alias(Shop $shop): bool
{
    Shop::withCount('parts as exists')->get();

    /** @psalm-check-type-exact $exists = bool */
    $exists = $shop->exists;

    return $exists;
}

/** @return list<mixed> */
function test_reads_aliases_declared_elsewhere(Shop $shop): array
{
    /** @psalm-check-type-exact $count = int|null */
    $count = $shop->tally_1813;
    /** @psalm-check-type-exact $exists = bool|null */
    $exists = $shop->has_orders_1813;
    /** @psalm-check-type-exact $sum = float|int|numeric-string|null */
    $sum = $shop->sum_1813;
    /** @psalm-check-type-exact $min = string|null */
    $min = $shop->cheapest_1813;
    /** @psalm-check-type-exact $max = string|null */
    $max = $shop->dearest_1813;
    /** @psalm-check-type-exact $avg = float|numeric-string|null */
    $avg = $shop->rating_1813;

    return [$count, $exists, $sum, $min, $max, $avg];
}

function test_read_inside_map_closure_of_the_declaring_query(): void
{
    Shop::query()->withExists(['parts as has_parts_1813' => fn(Builder $query): Builder => $query])->get()->map(function (Shop $shop): bool {
        /** @psalm-check-type-exact $has = bool|null */
        $has = $shop->has_parts_1813;

        return $has ?? false;
    });
}

function test_alias_declared_with_two_functions_is_their_union(Shop $shop): bool|int|null
{
    Shop::withCount('parts as stock_1813')->get();
    Shop::withExists('parts as stock_1813')->get();

    /** @psalm-check-type-exact $stock = bool|int|null */
    $stock = $shop->stock_1813;

    return $stock;
}

function test_chain_read_of_an_alias_is_unproven(): ?int
{
    /** @psalm-check-type-exact $count = int|null */
    $count = Shop::withCount('workOrders as chain_1813')->firstOrFail()->chain_1813;

    return $count;
}

function test_real_accessor_wins_over_a_declared_alias(): string
{
    /** @psalm-check-type-exact $name = string */
    $name = Customer::withCount('vehicles as display_name')->firstOrFail()->display_name;

    $customer = Customer::query()->withSum('vehicles as display_name', DB::raw('1'))->firstOrFail();
    /** @psalm-check-type-exact $summed = string */
    $summed = $customer->display_name;

    return $name . $summed;
}

function test_alias_of_a_relation_the_model_lacks_stays_undefined(Shop $shop): mixed
{
    // `vehicles` is a relation of Customer, not of Shop.
    Customer::withCount('vehicles as fleet_1813')->get();

    return $shop->fleet_1813;
}

function test_dynamic_alias_stays_undefined(Shop $shop, string $suffix): mixed
{
    Shop::withCount('workOrders as dynamic_' . $suffix)->get();

    return $shop->dynamic_1813;
}
?>
--EXPECTF--
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Shop::$fleet_1813 is not defined
UndefinedMagicPropertyFetch on line %d: Magic instance property App\Models\Shop::$dynamic_1813 is not defined
