<?php declare(strict_types=1);

use App\Models\Mechanic;
use App\Models\WorkOrder;

/**
 * Callers of a registered relation method see its `withPivot()` / `withTimestamps()` columns in TPivotModel (#1944),
 * unless the method declares its own pivot shape. Traces, not check-type: Psalm compares object
 * shapes inside an intersection by name only, so check-type cannot pin the keys.
 */
function relation_method_carries_with_pivot_columns(WorkOrder $order, Mechanic $mechanic): void
{
    $_parts = $order->parts();
    /** @psalm-trace $_parts */

    $_discounted = $order->discountedParts(); // error: Trace "$_parts: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed}, 'pivot'>"
    /** @psalm-trace $_discounted */

    $_priced = $order->pricedParts(); // error: Trace "$_discounted: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed, discount:mixed}, 'pivot'>"
    /** @psalm-trace $_priced */

    $_certified = $mechanic->certifiedSpecializations(); // error: Trace "$_priced: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:int}, 'pivot'>"
    /** @psalm-trace $_certified */

    $_stamped = $order->stampedParts(); // error: Trace "$_certified: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\MechanicSpecialization, App\Models\Mechanic, App\Models\SpecializationPivot&object{certified_at:null|string}, 'pivot'>"
    /** @psalm-trace $_stamped */

    $_renamed_stamp = $order->renamedStampParts(); // error: Trace "$_stamped: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, created_at:Illuminate\Support\Carbon|null, updated_at:Illuminate\Support\Carbon|null}, 'pivot'>"
    /** @psalm-trace $_renamed_stamp */

    $_branch_table = $order->branchTableParts(); // error: Trace "$_renamed_stamp: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed, made_at:mixed, changed_at:mixed}, 'pivot'>"
    /** @psalm-trace $_branch_table */

    $_branch_columns = $order->branchColumnParts(); // error: Trace "$_branch_table: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>"
    /** @psalm-trace $_branch_columns */

    $_branch_table_property = $order->branchTableParts; // error: Trace "$_branch_columns: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>"
    /** @psalm-trace $_branch_table_property */

    $_branch_columns_property = $order->branchColumnParts; // error: Trace "$_branch_table_property: App\Collections\PartCollection<int, App\Models\Part>"
    /** @psalm-trace $_branch_columns_property */ // error: Trace "$_branch_columns_property: App\Collections\PartCollection<int, App\Models\Part>"
}
?>
