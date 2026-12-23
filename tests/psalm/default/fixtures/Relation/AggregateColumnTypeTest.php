<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Shop;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1623
 *
 * withMin/withMax/withSum/withAvg accessors are typed from the aggregated column's RAW schema type
 * (never casts or `@property`). The type-test app has no migrations, so no column resolves here and
 * every accessor takes its unresolvable-column fallback. The per-column cells (int, float, string,
 * unsigned int) are covered by ModelAggregatePropertyHandlerTest::columnAwareType_maps_raw_column_type().
 */

function test_min_unresolvable_column_keeps_string_fallback(Shop $shop): void
{
                                                     
    $min = $shop->work_orders_min_price; \Psalm\Testing\assertType('string|null', $min);
    echo $min;
}

function test_max_unresolvable_column_keeps_string_fallback(Shop $shop): void
{
                                                     
    $max = $shop->work_orders_max_price; \Psalm\Testing\assertType('string|null', $max);
    echo $max;
}

function test_sum_unresolvable_column_admits_every_driver_result(Shop $shop): void
{
                                                                       
    $sum = $shop->work_orders_sum_amount; \Psalm\Testing\assertType('float|int|numeric-string|null', $sum);
    echo $sum;
}

function test_avg_is_never_a_plain_float(Shop $shop): void
{
                                                                   
    $avg = $shop->work_orders_avg_rating; \Psalm\Testing\assertType('float|numeric-string|null', $avg);
    echo $avg;
}

function test_polymorphic_relation_has_no_related_model(Shop $shop): void
{
    // MorphTo: the related model is not statically known, so the column cannot be resolved.
                                                                       
    $sum = $shop->shopable_sum_amount; \Psalm\Testing\assertType('float|int|numeric-string|null', $sum);
    echo $sum;
}

function test_proven_alias_sum_stays_nullable_and_unresolved(Shop $shop): void
{
    $shop->loadMax('workOrders as latest_price', 'price');
                                                     
    $max = $shop->latest_price; \Psalm\Testing\assertType('string|null', $max);
    echo $max;
}

function test_user_property_wins_over_column_aware_type(Customer $customer): void
{
                                                  
    $max = $customer->vehicles_max_year; \Psalm\Testing\assertType('int|null', $max);
    echo $max;
}

function test_user_property_wins_over_proven_column_aware_load(Customer $customer): void
{
    $customer->loadMax('vehicles', 'year');
                                                  
    $max = $customer->vehicles_max_year; \Psalm\Testing\assertType('int|null', $max);
    echo $max;
}
?>
