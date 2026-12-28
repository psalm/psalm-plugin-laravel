<?php declare(strict_types=1);

use App\Models\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use function Psalm\Testing\assertType;

/**
 * Negative coverage for https://github.com/psalm/psalm-plugin-laravel/issues/1613.
 *
 * Delegated relation bodies the parser cannot prove decline (the return-type handler yields null),
 * so Psalm's own inference stays: a declared non-relation type, a chain that changes the relation
 * class (`->one()`, declared as the new class, as a `Relation` supertype or as a union), an earlier
 * conditional return (in the delegating body, in the delegated helper, or between two factory
 * calls), a chain call that may swap the relation (`when()`) or leave it (`getRelated()`), a
 * helper with no parseable relation body, and a delegation cycle.
 */

function issue1613_non_relation_return_stays(Shop $shop): int
{
    $total = $shop->workOrderTotal();
    assertType('int', $total);
    return $total;
}

function issue1613_relation_class_change_declines(Shop $shop): HasOne
{
    $relation = $shop->firstWorkOrder();
    assertType('HasOne<Model, Model>', $relation);
    return $relation;
}

function issue1613_declared_supertype_declines(Shop $shop): Relation
{
    $relation = $shop->onlyWorkOrder();
    assertType('Relation<Model, Model, mixed>', $relation);
    return $relation;
}

function issue1613_declared_union_declines(Shop $shop): HasMany|HasOne
{
    $relation = $shop->workOrderOrFirst();
    assertType('HasMany<Model, Model>|HasOne<Model, Model>', $relation);
    return $relation;
}

function issue1613_conditional_return_declines(Shop $shop): HasMany
{
    $relation = $shop->workOrdersOrInvoices();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1613_when_chain_declines(Shop $shop): HasMany
{
    $relation = $shop->conditionalWorkOrders();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1613_get_related_chain_declines(Shop $shop): HasMany
{
    $relation = $shop->workOrderRevisions();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1613_helper_early_return_declines(Shop $shop): HasMany
{
    $relation = $shop->invoicesViaHelper();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1613_direct_early_return_declines(Shop $shop): HasMany
{
    $relation = $shop->invoicesOrWorkOrders();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1613_unparseable_helper_declines(Shop $shop): HasMany
{
    $relation = $shop->namedWorkOrders();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1613_cycle_declines(Shop $shop): HasMany
{
    $relation = $shop->cyclicWorkOrders();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}

function issue1613_cycle_partner_declines(Shop $shop): HasMany
{
    $relation = $shop->mirroredWorkOrders();
    assertType('HasMany<Model, Model>', $relation);
    return $relation;
}
?>
