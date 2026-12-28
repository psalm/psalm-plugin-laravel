<?php declare(strict_types=1);

use App\Models\Mechanic;
use App\Models\WorkOrder;
use function Psalm\Testing\assertType;

/**
 * Callers of a registered relation method see its `withPivot()` / `withTimestamps()` columns in TPivotModel (#1944),
 * unless the method declares its own pivot shape.
 */
function relation_method_carries_with_pivot_columns(WorkOrder $order, Mechanic $mechanic): void
{
    $_parts = $order->parts();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Part, WorkOrder, \Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed}, \'pivot\'>', $_parts);

    $_discounted = $order->discountedParts();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Part, WorkOrder, \Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed, discount:mixed}, \'pivot\'>', $_discounted);

    $_priced = $order->pricedParts();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Part, WorkOrder, \Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:int}, \'pivot\'>', $_priced);

    $_certified = $mechanic->certifiedSpecializations();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\MechanicSpecialization, Mechanic, \App\Models\SpecializationPivot&object{certified_at:null|string}, \'pivot\'>', $_certified);

    $_stamped = $order->stampedParts();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Part, WorkOrder, \Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, created_at:\Illuminate\Support\Carbon|null, updated_at:\Illuminate\Support\Carbon|null}, \'pivot\'>', $_stamped);

    $_renamed_stamp = $order->renamedStampParts();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Part, WorkOrder, \Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed, made_at:mixed, changed_at:mixed}, \'pivot\'>', $_renamed_stamp);

    $_branch_table = $order->branchTableParts();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Part, WorkOrder, \Illuminate\Database\Eloquent\Relations\Pivot, \'pivot\'>', $_branch_table);

    $_branch_columns = $order->branchColumnParts();
    assertType('\Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Part, WorkOrder, \Illuminate\Database\Eloquent\Relations\Pivot, \'pivot\'>', $_branch_columns);

    $_branch_table_property = $order->branchTableParts;
    assertType('\App\Collections\PartCollection<int, \App\Models\Part>', $_branch_table_property);

    $_branch_columns_property = $order->branchColumnParts;
    assertType('\App\Collections\PartCollection<int, \App\Models\Part>', $_branch_columns_property);
}
?>
