<?php declare(strict_types=1);

use App\Builders\VehicleBuilder;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Mechanic;
use App\Models\Part;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\Builder as QueryBuilder;
use function Psalm\Testing\assertType;

/**
 * Tests for MethodForwardingHandler: verifies that method calls on Eloquent Relations
 * preserve the Relation's generic type for fluent methods and pass through for terminals.
 */

// Builder method via @mixin (where is in Builder's declaring_method_ids)
function test_where_preserves_relation_type(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->where('active', true);
    assertType('HasOne<Invoice, WorkOrder>', $_);
}

// QueryBuilder-only method via __call
function test_orderBy_preserves_relation_type(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->orderBy('name');
    assertType('HasOne<Invoice, WorkOrder>', $_);
}

// Chained call across both
function test_chain_preserves_relation_type(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->where('active', true)->orderBy('name');
    assertType('HasOne<Invoice, WorkOrder>', $_);
}

// Non-fluent: get() from Relation stub returns custom collection (Invoice has InvoiceCollection)
function test_get_returns_collection(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->get();
    assertType('App\Collections\InvoiceCollection', $_);
}

// Mixin-only method NOT on Relation stubs
function test_mixin_only_preserves_relation_type(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->withoutGlobalScopes();
    assertType('HasOne<Invoice, WorkOrder>', $_);
}

// Builder::scopes() returns static|mixed. The fluent detector must match any
// self-like atomic in the union, not fail on the mixed branch.
function test_scopes_preserves_relation_type(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->scopes('urgent');
    assertType('HasOne<Invoice, WorkOrder>', $_);
}

// Different Relation subclass: BelongsToMany (verifies template params work beyond HasOne)
function test_belongsToMany_where_preserves_relation_type(): void {
    $r = (new WorkOrder())->parts();
    $_where = $r->where('active', true);
    /** @psalm-trace $_where */ // error: Trace "$_where: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed}, 'pivot'>"
}

function test_belongsToMany_orderBy_preserves_relation_type(): void {
    $r = (new WorkOrder())->parts();
    $_order = $r->orderBy('name');
    /** @psalm-trace $_order */ // error: Trace "$_order: Illuminate\Database\Eloquent\Relations\BelongsToMany<App\Models\Part, App\Models\WorkOrder, Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed}, 'pivot'>"
}

// Non-fluent: first() resolved via Relation stub (workaround for Psalm mixin template bug)
function test_first_returns_model_or_null(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->first();
    assertType('Invoice|null', $_);
}

// Terminal after chain: where()+orderBy() preserve HasOne, first() resolves via stub
function test_terminal_after_chain(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->where('active', true)->orderBy('name')->first();
    assertType('Invoice|null', $_);
}

// firstOrFail() via Relation stub returns TRelatedModel (no |null)
function test_firstOrFail_returns_model(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->firstOrFail();
    assertType('Invoice', $_);
}

// Non-fluent mixin method: count() returns int, not HasOne<Invoice, WorkOrder>
function test_count_returns_int_not_relation(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->count();
    assertType('int<0, max>', $_);
}

// HasManyThrough: 3 template params (verifies TGenericObject construction with varying arity)
function test_hasManyThrough_where_preserves_relation_type(): void {
    $r = (new Customer())->workOrders();
    $_ = $r->where('active', true);
    assertType('HasManyThrough<WorkOrder, Vehicle, Customer>', $_);
}

// limit() is a real method HasOne inherits from HasOneOrMany: Psalm checks the argument against its signature.
function test_limit_validates_arguments(): void {
    $r = (new WorkOrder())->invoice();
    $_ = $r->limit(10);
    assertType('HasOne<Invoice, WorkOrder>', $_);
}

/**
 * Each member of a union receiver keeps its own type: a fluent builder call returns the builder, not the relation.
 *
 * @param Builder<Vehicle>|HasMany<Vehicle, Customer> $query
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2688
 */
function test_union_with_builder_keeps_both(Builder|HasMany $query): string {
    $_mixin = $query->where('id', 1);
    assertType('Builder<Vehicle>|HasMany<Vehicle, Customer>', $_mixin);
    $_magic = $query->orderBy('id');
    assertType('Builder<Vehicle>|HasMany<Vehicle, Customer>', $_magic);

    return $_mixin instanceof HasMany ? $_mixin->getForeignKeyName() : 'builder';
}

/** @param VehicleBuilder<Vehicle>|HasMany<Vehicle, Customer> $query */
function test_union_with_custom_builder_keeps_both(VehicleBuilder|HasMany $query): void {
    $_ = $query->where('id', 1);
    assertType('VehicleBuilder<Vehicle>|HasMany<Vehicle, Customer>', $_);
}

/** @param HasMany<Vehicle, Customer> $relation */
function test_union_with_query_builder_keeps_both(QueryBuilder $builder, HasMany $relation, bool $flag): void {
    $_ = ($flag ? $builder : $relation)->orderBy('id');
    assertType('QueryBuilder|HasMany<Vehicle, Customer>', $_);
}
?>
