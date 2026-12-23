<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Shop;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1641
 *
 * `refresh()` drops only the aggregate facts ModelAggregateLoadHandler recorded. Narrowings the user
 * made on relations and attributes survive it, as they do for any other impure call.
 */
function test_refresh_keeps_a_relation_narrowing(Invoice $invoice): void
{
    \assert($invoice->billable instanceof Customer);
    $invoice->refresh();
                                                       
    $billable = $invoice->billable; \Psalm\Testing\assertType('Customer', $billable);
    echo $billable::class;
}

function test_refresh_keeps_an_attribute_narrowing(Customer $customer): void
{
    \assert($customer->email_verified_at !== null);
    $customer->refresh();
                                                                        
    $verifiedAt = $customer->email_verified_at; \Psalm\Testing\assertType('\\Carbon\\CarbonInterface', $verifiedAt);
    echo $verifiedAt::class;
}

function test_refresh_drops_the_aggregate_fact_but_keeps_the_user_narrowing(Shop $shop): void
{
    \assert($shop->shopable !== null);
    $shop->loadCount('workOrders')->refresh();
                                                                                  
    $shopable = $shop->shopable; \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Model', $shopable);
                                                    
    $count = $shop->work_orders_count; \Psalm\Testing\assertType('int|null', $count);
    echo $shopable::class, $count;
}
?>
