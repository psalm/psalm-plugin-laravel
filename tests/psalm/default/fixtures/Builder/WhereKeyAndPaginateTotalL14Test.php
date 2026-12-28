<?php
// psalm-tester: requires laravel/framework >=14.0.0
declare(strict_types=1);

use App\Models\Customer;
use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\LengthAwarePaginator;
use function Psalm\Testing\assertType;

function where_key(): void
{
    $_or = Customer::query()->whereKey(1)->whereKey([2, 3], 'or');
    assertType('Builder<Customer>', $_or);
    $_not = Customer::query()->whereKey(1, not: true);
    assertType('Builder<Customer>', $_not);
    $_orNot = Customer::query()->whereKeyNot(1, 'or');
    assertType('Builder<Customer>', $_orNot);
    $_subquery = Customer::query()->whereKey(WorkOrder::query()->select('customer_id'));
    assertType('Builder<Customer>', $_subquery);
}

function relation_total(Customer $customer, Mechanic $mechanic): void
{
    $_through = $customer->workOrders()->paginate(total: 100);
    assertType('LengthAwarePaginator<int, WorkOrder>', $_through);
    $_oneThrough = $mechanic->vehicleOwner()->paginate(total: static fn (): int => 100);
    assertType('LengthAwarePaginator<int, Customer>', $_oneThrough);
    $_pivot = $mechanic->specializations()->paginate(total: 100);
    assertType('LengthAwarePaginator<int, MechanicSpecialization&object{pivot: Pivot}>', $_pivot);
}
