--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('14.0.0');
--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;

function where_key(): void
{
    $_or = Customer::query()->whereKey(1)->whereKey([2, 3], 'or');
    /** @psalm-check-type-exact $_or = Builder<Customer> */
    $_not = Customer::query()->whereKey(1, not: true);
    /** @psalm-check-type-exact $_not = Builder<Customer> */
    $_orNot = Customer::query()->whereKeyNot(1, 'or');
    /** @psalm-check-type-exact $_orNot = Builder<Customer> */
    $_subquery = Customer::query()->whereKey(WorkOrder::query()->select('customer_id'));
    /** @psalm-check-type-exact $_subquery = Builder<Customer> */
}

function relation_total(Customer $customer, Mechanic $mechanic): void
{
    $_through = $customer->workOrders()->paginate(total: 100);
    /** @psalm-check-type-exact $_through = LengthAwarePaginator<int, WorkOrder> */
    $_oneThrough = $mechanic->vehicleOwner()->paginate(total: static fn (): int => 100);
    /** @psalm-check-type-exact $_oneThrough = LengthAwarePaginator<int, Customer> */
    $_pivot = $mechanic->specializations()->paginate(total: 100);
    /** @psalm-check-type-exact $_pivot = LengthAwarePaginator<int, MechanicSpecialization&object{pivot: Pivot}> */
}
--EXPECTF--
