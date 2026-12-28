<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Mechanic;
use App\Models\MechanicSpecialization;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use function Psalm\Testing\assertType;

/**
 * Regression for https://github.com/psalm/psalm-plugin-laravel/issues/1051
 * and https://github.com/psalm/psalm-plugin-laravel/issues/1052.
 *
 * #1051: paginate() forwarded through a relation must keep the related-model
 * template (HasMany<Vehicle, …>::paginate() => LengthAwarePaginator<int, Vehicle>),
 * not collapse it to the `Model` bound of TRelatedModel.
 *
 * #1052: the paginator must be the concrete Illuminate\Pagination class, so the
 * concrete-only surface (getCollection(), …) resolves on the result.
 */

function relation_paginate_keeps_template(Customer $customer): void
{
    $_paginator = $customer->vehicles()->paginate();

    // #1052/#978 — getCollection() lives on the concrete AbstractPaginator only.
    // #1384 — and narrows to Eloquent\Collection since TValue (Vehicle) is a Model.
    $_collection = $customer->vehicles()->paginate()->getCollection();
    assertType('LengthAwarePaginator<int, Vehicle>', $_paginator);
    assertType('Collection<int, Vehicle>', $_collection);
}

function relation_simple_paginate_keeps_template(Customer $customer): void
{
    $_paginator = $customer->vehicles()->simplePaginate();
    assertType('Paginator<int, Vehicle>', $_paginator);
}

function relation_cursor_paginate_keeps_template(Customer $customer): void
{
    $_paginator = $customer->vehicles()->cursorPaginate();
    assertType('CursorPaginator<int, Vehicle>', $_paginator);
}

function has_many_through_paginate_keeps_template(Customer $customer): void
{
    $_paginator = $customer->workOrders()->paginate();

    $_simple = $customer->workOrders()->simplePaginate();
    assertType('LengthAwarePaginator<int, WorkOrder>', $_paginator);

    $_cursor = $customer->workOrders()->cursorPaginate();
    assertType('Paginator<int, WorkOrder>', $_simple);
    assertType('CursorPaginator<int, WorkOrder>', $_cursor);
}

function belongs_to_many_paginate_keeps_pivot(Mechanic $mechanic): void
{
    $_paginator = $mechanic->specializations()->paginate();
    assertType('LengthAwarePaginator<int, MechanicSpecialization&object{pivot: Pivot}>', $_paginator);
}

/**
 * BelongsTo extends Relation directly (not HasOneOrMany), so this pins the fix to the
 * BASE Relation class. If paginate() were ever moved down to HasOneOrMany, every case
 * above would still pass while this one would regress — that is exactly what it guards.
 */
function belongs_to_paginate_keeps_template(Part $part): void
{
    $_paginator = $part->supplier()->paginate();
    assertType('LengthAwarePaginator<int, Supplier>', $_paginator);
}

/**
 * HasOneThrough is the OTHER subclass of HasOneOrManyThrough (alongside HasManyThrough),
 * so this guards the contract->concrete change on that stub for the has-one branch.
 */
function has_one_through_paginate_keeps_template(Mechanic $mechanic): void
{
    $_paginator = $mechanic->vehicleOwner()->paginate();

    $_simple = $mechanic->vehicleOwner()->simplePaginate();
    assertType('LengthAwarePaginator<int, Customer>', $_paginator);

    $_cursor = $mechanic->vehicleOwner()->cursorPaginate();
    assertType('Paginator<int, Customer>', $_simple);
    assertType('CursorPaginator<int, Customer>', $_cursor);
}

/**
 * The base Relation forwards to Eloquent\Builder::paginate via __call, so its paginate()
 * carries the Closure $perPage and the fifth $total argument. These named-argument calls
 * must type-check (no TooManyArguments / InvalidArgument) and keep the template.
 */
function relation_paginate_accepts_total_and_closure(Customer $customer): void
{
    $_total = $customer->vehicles()->paginate(total: 100);

    $_closure = $customer->vehicles()->paginate(perPage: fn (int $total): int => $total, total: fn (): int => 100);
    assertType('LengthAwarePaginator<int, Vehicle>', $_total);
    assertType('LengthAwarePaginator<int, Vehicle>', $_closure);
}
?>
