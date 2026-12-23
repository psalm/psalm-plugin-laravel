<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\DamageReport;
use App\Models\Mechanic;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use function Psalm\Testing\assertType;

/**
 * Regression for https://github.com/psalm/psalm-plugin-laravel/issues/1647.
 *
 * A direct factory chain used to report the factory's class even when a chained call changes it:
 * `hasMany()->one()` is a HasOne at runtime. `one()` now maps HasMany / MorphMany / HasManyThrough
 * to their single-result siblings (later calls resolve against the mapped class), a resolvable
 * chain call that leaves the relation (`getQuery()`) declines, and so does a parsed class that is
 * not the declared one.
 */

function issue1647_has_many_one(Shop $shop): HasOne
{
    $relation = $shop->lastWorkOrder();
    assertType('HasOne<WorkOrder, Shop>', $relation);
    return $relation;
}

function issue1647_morph_many_one(Shop $shop): MorphOne
{
    $relation = $shop->lastSupplier();
    assertType('MorphOne<Supplier, Shop>', $relation);
    return $relation;
}

function issue1647_has_many_through_one(Shop $shop): HasOneThrough
{
    $relation = $shop->lastMechanic();
    assertType('HasOneThrough<Mechanic, Vehicle, Shop>', $relation);
    return $relation;
}

function issue1647_one_then_latest_of_many(Shop $shop): HasOne
{
    $relation = $shop->latestOfManyWorkOrder();
    assertType('HasOne<WorkOrder, Shop>', $relation);
    return $relation;
}

function issue1647_has_many_one_property(Shop $shop): ?WorkOrder
{
    $workOrder = $shop->lastWorkOrder;
    assertType('WorkOrder|null', $workOrder);
    return $workOrder;
}

function issue1647_morph_many_one_property(Shop $shop): ?Supplier
{
    $supplier = $shop->lastSupplier;
    assertType('Supplier|null', $supplier);
    return $supplier;
}

function issue1647_has_many_through_one_property(Shop $shop): ?Mechanic
{
    $mechanic = $shop->lastMechanic;
    assertType('Mechanic|null', $mechanic);
    return $mechanic;
}

function issue1647_non_self_chain_call_declines(Shop $shop): Builder
{
    $query = $shop->workOrderQuery();
    assertType('Builder<Model>', $query);
    return $query;
}

function issue1647_non_self_chain_call_declines_without_declared_type(Shop $shop): mixed
{
    /** @psalm-suppress MixedAssignment */
    $query = $shop->untypedWorkOrderQuery();
    assertType('mixed', $query);
    return $query;
}

function issue1647_declared_class_mismatch_declines(Shop $shop): HasOne
{
    $relation = $shop->mismatchedWorkOrder();
    assertType('HasOne<Model, Model>', $relation);
    return $relation;
}

function issue1647_query_builder_only_method_keeps_relation(Shop $shop): HasMany
{
    $relation = $shop->beforeCallbackWorkOrders();
    assertType('HasMany<WorkOrder, Shop>', $relation);
    return $relation;
}

function issue1647_passthru_method_declines(Shop $shop): mixed
{
    /** @psalm-suppress MixedAssignment */
    $result = $shop->untypedWorkOrdersExist();
    assertType('mixed', $result);
    return $result;
}

function issue1647_new_instance_apply_scopes_declines(Shop $shop): mixed
{
    /** @psalm-suppress MixedAssignment */
    $result = $shop->untypedScopedWorkOrders();
    assertType('mixed', $result);
    return $result;
}

function issue1647_dynamic_method_name_declines(Shop $shop): mixed
{
    /** @psalm-suppress MixedAssignment */
    $result = $shop->untypedDynamicChainWorkOrders();
    assertType('mixed', $result);
    return $result;
}

function issue1647_union_mismatch_declines(Shop $shop): HasMany|Builder
{
    $relation = $shop->unionMismatchedWorkOrder();
    assertType('HasMany<Model, Model>|Builder<Model>', $relation);
    return $relation;
}

function issue1647_union_containing_parsed_class_maps(Shop $shop): HasOne|HasMany
{
    $relation = $shop->unionLastWorkOrder();
    assertType('HasOne<WorkOrder, Shop>', $relation);
    return $relation;
}

function issue1647_nullable_declaration_maps(Shop $shop): HasOne
{
    $relation = $shop->nullableLastWorkOrder();
    assertType('HasOne<WorkOrder, Shop>', $relation);
    return $relation;
}

function issue1647_scalar_union_declines(Shop $shop): HasMany|false
{
    $relation = $shop->scalarUnionWorkOrder();
    assertType('HasMany<Model, Model>|false', $relation);
    return $relation;
}

function issue1647_template_bound_declines(Shop $shop): Relation
{
    $relation = $shop->templatedBoundWorkOrder(HasMany::class);
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1647_intersection_declines(Shop $shop): HasOne
{
    $relation = $shop->intersectionWorkOrder();
    assertType('HasOne<WorkOrder, Shop>&Countable', $relation);
    return $relation;
}

function issue1647_wider_docblock_declines(Shop $shop): Relation
{
    $relation = $shop->widerDocblockWorkOrder();
    assertType('Relation<Model, Model, mixed>', $relation);
    return $relation;
}
?>
