<?php declare(strict_types=1);

use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1623
 *
 * `{relation}_count` / `{relation}_exists` are `int|null` / `bool|null` when nothing proves the
 * aggregate was loaded. When the code proves it (model `$withCount` default, in-place
 * `loadCount()` on a variable, an assigned or directly-fetched query chain) the type is precise.
 * Negative counterparts live in AggregateAccessorUnprovenTest.phpt.
 */

// --- 1. Model $withCount defaults (Shop::$withCount = ['artists', 'suppliers as supplier_total']) ---

function test_with_count_default_conventional_name(Shop $shop): void
{
                                                       
    $count = $shop->artists_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_with_count_default_alias_entry(Shop $shop): void
{
                                                       
    $count = $shop->supplier_total; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

// --- 2. In-place load on a variable ---

function test_load_count_in_place(Shop $shop): void
{
    $shop->loadCount('workOrders');
                                                       
    $count = $shop->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_load_count_variadic(Shop $shop): void
{
    $shop->loadCount('workOrders', 'parts');
                                                        
    $orders = $shop->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $orders);
                                                       
    $parts = $shop->parts_count; \Psalm\Testing\assertType('int<0, max>', $parts);
    echo $orders, $parts;
}

function test_load_count_list(Shop $shop): void
{
    $shop->loadCount(['workOrders', 'parts']);
                                                       
    $parts = $shop->parts_count; \Psalm\Testing\assertType('int<0, max>', $parts);
    echo $parts;
}

function test_load_count_keyed_closure(Shop $shop): void
{
    $shop->loadCount(['workOrders' => static fn (Builder $query): Builder => $query]);
                                                       
    $count = $shop->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_load_exists_in_place(Shop $shop): void
{
    $shop->loadExists('workOrders');
                                                 
    $exists = $shop->work_orders_exists; \Psalm\Testing\assertType('bool', $exists);
    echo $exists;
}

function test_load_count_alias(Shop $shop): void
{
    $shop->loadCount('workOrders as total_orders');
                                                       
    $count = $shop->total_orders; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_load_count_alias_is_case_insensitive(Shop $shop): void
{
    $shop->loadCount('workOrders AS total_orders');
                                                       
    $count = $shop->total_orders; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_load_sum_alias(Shop $shop): void
{
    $shop->loadSum('workOrders as total_price', 'price');
                                                                       
    $sum = $shop->total_price; \Psalm\Testing\assertType('float|int|numeric-string|null', $sum);
    echo $sum;
}

function test_chained_loads_compose(Shop $shop): void
{
    $shop->loadCount('workOrders')->loadExists('parts');
                                                       
    $count = $shop->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $count);
                                                 
    $exists = $shop->parts_exists; \Psalm\Testing\assertType('bool', $exists);
    echo $count, $exists;
}

function test_load_count_snake_case_relation(Shop $shop): void
{
    $shop->loadCount('damage_reports');
                                                       
    $count = $shop->damage_reports_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

// --- 3. Assignment from a query chain ---

function test_assigned_chain_first_or_fail(): void
{
    $shop = Shop::query()->withCount('workOrders')->where('id', 1)->firstOrFail();
                                                       
    $count = $shop->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_assigned_chain_static_with_exists(): void
{
    $shop = Shop::withExists('workOrders')->findOrFail(1);
                                                 
    $exists = $shop->work_orders_exists; \Psalm\Testing\assertType('bool', $exists);
    echo $exists;
}

function test_assigned_chain_alias(): void
{
    $shop = Shop::withCount('workOrders as total_orders')->firstOrFail();
                                                       
    $count = $shop->total_orders; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_assigned_chain_with_sum_alias(): void
{
    $shop = Shop::query()->withSum('workOrders as total_price', 'price')->sole();
                                                                       
    $sum = $shop->total_price; \Psalm\Testing\assertType('float|int|numeric-string|null', $sum);
    echo $sum;
}

function test_assigned_chain_same_function_alias_last_wins(): void
{
    $shop = Shop::withCount('workOrders as total')->withCount('parts as total')->firstOrFail();
                                                       
    $total = $shop->total; \Psalm\Testing\assertType('int<0, max>', $total);
    echo $total;
}

function test_chained_loads_same_function_alias_last_wins(Shop $shop): void
{
    $shop->loadCount('workOrders as total')->loadCount('parts as total');
                                                       
    $total = $shop->total; \Psalm\Testing\assertType('int<0, max>', $total);
    echo $total;
}

function test_read_then_load_exists_in_place(Shop $shop): void
{
    // The unproven read is cached as `bool|null`; the load must replace it, not decline.
    $before = $shop->parts_exists;
    $shop->loadExists('parts');
                                                
    $after = $shop->parts_exists; \Psalm\Testing\assertType('bool', $after);
    echo $before, $after;
}

function test_in_place_exists_then_count_same_alias_last_write_wins(Shop $shop): void
{
    $shop->loadExists('parts as total');
    $shop->loadCount('workOrders as total');
                                                       
    $total = $shop->total; \Psalm\Testing\assertType('int<0, max>', $total);
    echo $total;
}

function test_assigned_chain_through_relation(Shop $shop): void
{
    $order = $shop->workOrders()->withCount('parts')->where('status', 'open')->firstOrFail();
                                                       
    $count = $order->parts_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

// --- 4. Direct chain fetch ---

function test_direct_chain_fetch(): void
{
                                                       
    $count = Shop::withCount('workOrders')->firstOrFail()->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_select_raw_appends_columns_and_keeps_the_proof(): void
{
                                                       
    $count = Shop::withCount('workOrders')->selectRaw('1 as one')->firstOrFail()->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_direct_load_chain_fetch(Shop $shop): void
{
                                                       
    $count = $shop->loadCount('workOrders')->work_orders_count; \Psalm\Testing\assertType('int<0, max>', $count);
    echo $count;
}

function test_direct_load_exists_chain_fetch(Shop $shop): void
{
                                                 
    $exists = $shop->loadExists('workOrders')->work_orders_exists; \Psalm\Testing\assertType('bool', $exists);
    echo $exists;
}

// --- #1623 reproducer stays clean: the left side of `??` is unproven, the right side proven ---

function test_issue_1623_null_coalesce_reproducer(Shop $shop): void
{
                                               
    $count = $shop->work_orders_count ?? $shop->loadCount('workOrders')->work_orders_count; \Psalm\Testing\assertType('int', $count);
    echo $count;
}
?>
