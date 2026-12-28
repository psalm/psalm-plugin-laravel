<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use function Psalm\Testing\assertType;

/**
 * Verify that relation stubs accept multi-param generics matching Laravel's native annotations.
 * HasOne<Related, Declaring>, HasManyThrough<Related, Intermediate, Declaring>, etc.
 */

function test_hasOne_returns_typed_relation(): HasOne
{
    return (new WorkOrder())->invoice();
}

function test_belongsToMany_returns_typed_relation(): BelongsToMany
{
    return (new WorkOrder())->parts();
}

function test_hasManyThrough_returns_typed_relation(): HasManyThrough
{
    return (new Customer())->workOrders();
}

/**
 * Generic params now propagate through user-defined relation methods directly via the
 * ModelRelationReturnTypeHandler — no @var coercion required. getRelated()/getParent()
 * resolve through the existing relation stubs once the called-on type carries the
 * right template params.
 */
function test_hasOne_getRelated_returns_invoice(): Invoice
{
    $relation = (new WorkOrder())->invoice();
    assertType('HasOne<Invoice, WorkOrder>', $relation);
    return $relation->getRelated();
}

function test_hasOne_getParent_returns_workOrder(): WorkOrder
{
    $relation = (new WorkOrder())->invoice();
    return $relation->getParent();
}
/**
 * Relation method return types: fluent methods return self, terminal methods return models/collections.
 */

function test_latest_preserves_relation_type(): HasOne
{
    $relation = (new WorkOrder())->invoice();
    $latest = $relation->latest();
    assertType('HasOne<Invoice, WorkOrder>', $latest);
    return $latest;
}

/** @return \App\Collections\InvoiceCollection */
function test_get_returns_collection(): \App\Collections\InvoiceCollection
{
    $relation = (new WorkOrder())->invoice();
    $collection = $relation->get();
    assertType('\\App\\Collections\\InvoiceCollection', $collection);
    return $collection;
}

function test_sole_returns_model(): Invoice
{
    $relation = (new WorkOrder())->invoice();
    $model = $relation->sole();
    assertType('Invoice', $model);
    return $model;
}

/**
 * Relation::select() accepts variadic string arguments (forwarded to Query\Builder::select).
 * Laravel uses func_get_args() so callers can write ->select('id', 'name') instead of ->select(['id', 'name']).
 */
function test_select_variadic_on_relation(): HasOne
{
    $relation = (new WorkOrder())->invoice();
    return $relation->select('id', 'name', 'created_at');
}

// where(), orderBy(), and chained calls on Relations are tested in
// ForwardingHandlerTest.php — the MethodForwardingHandler now
// preserves Relation generic types for both mixin and __call paths.
?>
