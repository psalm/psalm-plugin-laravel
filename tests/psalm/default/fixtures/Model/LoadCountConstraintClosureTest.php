<?php declare(strict_types=1);

use App\Models\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Regression tests for psalm/psalm-plugin-laravel#1163.
 *
 * loadCount() applies its constraint closure through Builder::callScope():
 *
 *   // loadCount() -> loadAggregate() -> Builder::withAggregate()
 *   // Illuminate\Database\Eloquent\Builder::callScope()
 *   array_unshift($parameters, $this); // $this is the Builder from withAggregate()
 *   $scope(...$parameters);
 *
 * So the closure receives an Eloquent\Builder, NOT a Relation, and a closure
 * that (correctly) type-hints Builder must be accepted.
 *
 * Contrast with load() / loadMissing(): their eager-load path calls
 * $constraints($relation) (Builder::eagerLoadRelation), genuinely passing a
 * Relation — those stubs keep callable(Relation). The clean Relation-closure
 * cases below pin both, so a later "unify the families" edit cannot silently
 * flip them to Builder and re-break Relation-closure users.
 *
 * Scope: the stub fallbacks that hold where RelationCallbackParamsHandler does
 * not type the closure (a computed key, an unresolved relation). Model::loadCount
 * and the Eloquent Collection aggregates (loadAggregate, loadCount, ...,
 * loadExists) declare callable(Builder); the other Model aggregates keep
 * Laravel's `array|string` and the Builder ones `mixed`/`string|array`. Laravel's
 * own Collection docblock mistypes the closure as callable(Relation<*, *, *>);
 * our stubs deliberately diverge to Builder, so do not "sync" them back. A
 * literal relation key gets the related model's builder from the handler, see
 * tests/psalm/default/fixtures/Relation/AggregateConstraintParamTest.php.
 *
 * Uses the autoloadable Shop archetype so the per-model handler is registered.
 */

/**
 * Closure correctly type-hinting Builder — the issue's repro. Must NOT error.
 */
function test_load_count_accepts_builder_closure(Shop $shop): Shop
{
    return $shop->loadCount([
        'workOrders' => static fn (Builder $query): Builder => $query->where('status', 'active'),
    ]);
}

/**
 * Contrast: load() and loadMissing() genuinely receive a Relation, so a
 * Relation-typed closure must stay clean on both. Guards the load/loadCount
 * asymmetry the fix introduces — a blanket "type them all as Builder" edit, or a
 * selective flip of either method, reddens one of these cases.
 */
function test_load_family_accepts_relation_closure(Shop $shop): Shop
{
    $shop->load([
        'workOrders' => static fn (Relation $query): Relation => $query,
    ]);

    return $shop->loadMissing([
        'workOrders' => static fn (Relation $query): Relation => $query,
    ]);
}

/**
 * Eloquent Collection aggregates run the same Builder::withAggregate(): under a
 * computed key (the stub fallback) a Builder closure is accepted.
 *
 * @param Collection<int, Shop> $shops
 */
function test_collection_load_count_accepts_builder_closure(Collection $shops, string $relation): void
{
    $shops->loadCount([
        $relation => static fn (Builder $query): Builder => $query->where('status', 'active'),
    ]);
}

/**
 * And a Relation closure is reported: it would receive a Builder at runtime.
 *
 * @param Collection<int, Shop> $shops
 */
function test_collection_load_sum_rejects_relation_closure(Collection $shops, string $relation): void
{
    $shops->loadSum([ // error: InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::loadSum expects array<array-key, array<array-key, mixed>|callable[impure](Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model>):mixed|string>|string, but non-empty-array<string, Closure[pure](Illuminate\Database\Eloquent\Relations\Relation):Illuminate\Database\Eloquent\Relations\Relation<Illuminate\Database\Eloquent\Model, Illuminate\Database\Eloquent\Model, mixed>> provided"
        $relation => static fn (Relation $query): Relation => $query,
    ], 'total');
}

/**
 * Plain string / variadic form — must stay clean.
 */
function test_load_count_accepts_string(Shop $shop): Shop
{
    return $shop->loadCount('workOrders');
}

/**
 * Wrong closure param type — must still raise InvalidArgument. This proves the
 * argument stays a typed callable(Builder) and was not loosened to mixed.
 */
function test_load_count_wrong_param_type_errors(Shop $shop): Shop
{
    $_ = $shop->loadCount([ // error: InvalidArgument "offset 'workOrders' expects Closure[impure](App\Builders\WorkOrderBuilder<App\Models\WorkOrder>):mixed, Closure[pure](string):string provided"
        'workOrders' => static fn (string $query): string => $query,
    ]);

    return $shop->loadCount([ // error: InvalidArgument "Argument 1 of App\Models\Shop::loadCount expects array{workOrders?: Closure[impure](App\Builders\WorkOrderBuilder<App\Models\WorkOrder>):mixed, ...<array-key, array<array-key, mixed>|callable[impure](Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model>):mixed|string>}, but array{workOrders: Closure[pure](string):string} provided"
        'workOrders' => static fn (string $query): string => $query,
    ]);
}
?>
