<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Shop;
use function Psalm\Testing\assertType;

/**
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1641
 *
 * `refresh()` drops the aggregate facts ModelAggregateLoadHandler recorded. Narrowings the user made on
 * relations and attributes survive it; a nullable one may be null again, but its use without a null check
 * is not reported.
 */
function test_refresh_keeps_a_relation_narrowing(Invoice $invoice): void
{
    \assert($invoice->billable instanceof Customer);
    $invoice->refresh();
    $billable = $invoice->billable;
    assertType('Customer|null', $billable);
    echo $billable::class;
}

function test_a_kept_relation_narrowing_needs_no_null_check(Invoice $invoice): string
{
    \assert($invoice->billable instanceof Customer);
    $invoice->refresh();
    return $invoice->billable->id;
}

function test_refresh_keeps_an_attribute_narrowing(Customer $customer): void
{
    \assert($customer->email_verified_at !== null);
    $customer->refresh();
    $verifiedAt = $customer->email_verified_at;
    assertType('\\Carbon\\CarbonInterface|null', $verifiedAt);
    echo $verifiedAt::class;
}

function test_a_kept_attribute_narrowing_needs_no_null_check(Customer $customer): \Carbon\CarbonInterface
{
    \assert($customer->email_verified_at !== null);
    $customer->refresh();
    return $customer->email_verified_at;
}

function test_refresh_drops_the_aggregate_fact_but_keeps_the_user_narrowing(Shop $shop): void
{
    \assert($shop->shopable !== null);
    $shop->loadCount('workOrders')->refresh();
    $shopable = $shop->shopable;
    assertType('\\Illuminate\\Database\\Eloquent\\Model|null', $shopable);
    $count = $shop->work_orders_count;
    assertType('int|null', $count);
    echo $shopable::class, $count;
}
?>
