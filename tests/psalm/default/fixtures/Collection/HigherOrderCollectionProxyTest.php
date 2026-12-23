<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\HigherOrderCollectionProxy;
use Illuminate\Support\LazyCollection;

class Customer extends Model
{
    use SoftDeletes;

    public function getPrice(): float
    {
        return 0.0;
    }
}

/** @extends EloquentCollection<int, Customer> */
final class CustomerCollection extends EloquentCollection {}

/**
 * Reorders the templates: its first type argument is the item, not the key.
 *
 * @template TValue
 * @template TKey of array-key
 * @extends Collection<TKey, TValue>
 */
final class ValuesFirstCollection extends Collection {}


/**
 * HigherOrderCollectionProxy: $collection->each->method() pattern.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/511
 */
final class HigherOrderCollectionProxyTest
{
    /**
     * The most common use case: ->each->delete() for side effects.
     * @param EloquentCollection<int, Customer> $users
     */
    public function eachDeleteEloquent(EloquentCollection $users): void
    {
        $_result = $users->each->delete();
                                                                                    \Psalm\Testing\assertType('EloquentCollection<int, Customer>', $_result);
    }

    /**
     * each returns the same collection (passthrough).
     * @param Collection<int, Customer> $users
     */
    public function eachReturnType(Collection $users): void
    {
        $_result = $users->each->delete();
                                                                            \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
    }

    /**
     * LazyCollection also supports the proxy pattern.
     * @param LazyCollection<int, Customer> $users
     */
    public function eachLazyCollection(LazyCollection $users): void
    {
        $_result = $users->each->delete();
                                                                                \Psalm\Testing\assertType('LazyCollection<int, Customer>', $_result);
    }

    /**
     * map returns Collection<TKey, TMethodReturn>.
     * @param Collection<int, Customer> $users
     */
    public function mapReturnType(Collection $users): void
    {
        $_result = $users->map->getKey();
                                                                              \Psalm\Testing\assertType('Collection<int, int|string>', $_result);
    }

    /**
     * map on LazyCollection returns LazyCollection (LazyCollection::map() is static).
     * @param LazyCollection<int, Customer> $users
     */
    public function mapLazyCollectionReturnType(LazyCollection $users): void
    {
        $_result = $users->map->getKey();
                                                                                  \Psalm\Testing\assertType('LazyCollection<int, int|string>', $_result);
    }

    /**
     * map on EloquentCollection falls back to Support\Collection when the mapped values
     * are not Model instances — mirrors EloquentCollection::map() @psalm-return conditional.
     * @param EloquentCollection<int, Customer> $users
     */
    public function mapEloquentCollectionReturnType(EloquentCollection $users): void
    {
        $_result = $users->map->getKey();
                                                                              \Psalm\Testing\assertType('Collection<int, int|string>', $_result);
    }

    /**
     * filter returns the same collection (passthrough).
     * @param Collection<int, Customer> $users
     */
    public function filterReturnType(Collection $users): void
    {
        $_result = $users->filter->isClean();
                                                                            \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
    }

    /**
     * contains returns bool.
     * @param Collection<int, Customer> $users
     */
    public function containsReturnType(Collection $users): void
    {
        $_result = $users->contains->trashed();
                                                       \Psalm\Testing\assertType('bool', $_result);
    }

    /**
     * every returns bool.
     * @param Collection<int, Customer> $users
     */
    public function everyReturnType(Collection $users): void
    {
        $_result = $users->every->getKey();
                                                       \Psalm\Testing\assertType('bool', $_result);
    }

    /**
     * some (alias for contains) returns bool.
     * @param Collection<int, Customer> $users
     */
    public function someReturnType(Collection $users): void
    {
        $_result = $users->some->trashed();
                                                       \Psalm\Testing\assertType('bool', $_result);
    }

    /**
     * sum always returns int|float — the + accumulator produces int|float regardless of
     * what the callee returns. String-returning methods (e.g. getKey() on UUID models)
     * would cause a TypeError at runtime, so we don't narrow to the callee type.
     * @param Collection<int, Customer> $users
     */
    public function sumReturnType(Collection $users): void
    {
        $_result = $users->sum->getKey();
                                                            \Psalm\Testing\assertType('float|int', $_result);
    }

    /**
     * sum with a purely numeric callee (float) — still int|float, not narrowed to float.
     * Guards against a future regression where the callee type leaks into the sum return.
     * @param Collection<int, Customer> $users
     */
    public function sumWithNumericCalleeReturnType(Collection $users): void
    {
        $_result = $users->sum->getPrice();
                                                            \Psalm\Testing\assertType('float|int', $_result);
    }

    /**
     * avg returns float|int|null (matches Laravel's actual return type).
     * @param Collection<int, Customer> $users
     */
    public function avgReturnType(Collection $users): void
    {
        $_result = $users->avg->getKey();
                                                                 \Psalm\Testing\assertType('float|int|null', $_result);
    }

    /**
     * reject returns the same collection (passthrough).
     * @param Collection<int, Customer> $users
     */
    public function rejectReturnType(Collection $users): void
    {
        $_result = $users->reject->trashed();
                                                                            \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
    }

    /**
     * sortBy returns the same collection (passthrough).
     * @param Collection<int, Customer> $users
     */
    public function sortByReturnType(Collection $users): void
    {
        $_result = $users->sortBy->getKey();
                                                                            \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
    }

    /**
     * keyBy returns collection with array-key keys.
     * @param Collection<int, Customer> $users
     */
    public function keyByReturnType(Collection $users): void
    {
        $_result = $users->keyBy->getKey();
                                                                                  \Psalm\Testing\assertType('Collection<array-key, Customer>', $_result);
    }

    /**
     * first returns TValue|null.
     * @param Collection<int, Customer> $users
     */
    public function firstReturnType(Collection $users): void
    {
        $_result = $users->first->trashed();
                                                                \Psalm\Testing\assertType('Customer|null', $_result);
    }

    /**
     * last returns TValue|null.
     * @param Collection<int, Customer> $users
     */
    public function lastReturnType(Collection $users): void
    {
        $_result = $users->last->trashed();
                                                                \Psalm\Testing\assertType('Customer|null', $_result);
    }

    /**
     * unique returns the same collection (passthrough).
     * @param Collection<int, Customer> $users
     */
    public function uniqueReturnType(Collection $users): void
    {
        $_result = $users->unique->getKey();
                                                                            \Psalm\Testing\assertType('Collection<int, Customer>', $_result);
    }

    /**
     * flatMap returns Collection<array-key, mixed> (keys are controlled by the callback).
     * @param Collection<int, Customer> $users
     */
    public function flatMapReturnType(Collection $users): void
    {
        $_result = $users->flatMap->getKey();
                                                                               \Psalm\Testing\assertType('Collection<array-key, mixed>', $_result);
    }

    /**
     * groupBy returns nested collection with array-key outer keys.
     * @param Collection<int, Customer> $users
     */
    public function groupByReturnType(Collection $users): void
    {
        $_result = $users->groupBy->getKey();
                                                                                                   \Psalm\Testing\assertType('Collection<array-key, Collection<int, Customer>>', $_result);
    }

    /**
     * groupBy with string-keyed collection re-indexes inner keys to int.
     * @param Collection<string, Customer> $users
     */
    public function groupByStringKeysReturnType(Collection $users): void
    {
        $_result = $users->groupBy->getKey();
                                                                                                   \Psalm\Testing\assertType('Collection<array-key, Collection<int, Customer>>', $_result);
    }

    /**
     * partition returns nested collection.
     * @param Collection<int, Customer> $users
     */
    public function partitionReturnType(Collection $users): void
    {
        $_result = $users->partition->trashed();
                                                                                             \Psalm\Testing\assertType('Collection<int, Collection<int, Customer>>', $_result);
    }


    /**
     * max returns the called method result|null — null for empty collections (reduce() with null initial value).
     * @param Collection<int, Customer> $users
     */
    public function maxReturnType(Collection $users): void
    {
        $_result = $users->max->getKey();
                                                                  \Psalm\Testing\assertType('int|string|null', $_result);
    }

    /**
     * min returns the called method result|null — null for empty collections (reduce() with null initial value).
     * @param Collection<int, Customer> $users
     */
    public function minReturnType(Collection $users): void
    {
        $_result = $users->min->getKey();
                                                                  \Psalm\Testing\assertType('int|string|null', $_result);
    }

    /**
     * max with a numeric callee — callee type is preserved with null added for empty collections.
     * Contrasts with sum: max preserves the callee return type; sum always returns int|float.
     * @param Collection<int, Customer> $users
     */
    public function maxWithNumericCalleeReturnType(Collection $users): void
    {
        $_result = $users->max->getPrice();
                                                             \Psalm\Testing\assertType('float|null', $_result);
    }

    /**
     * min with a numeric callee — same semantics as max (callee type preserved, null added).
     * @param Collection<int, Customer> $users
     */
    public function minWithNumericCalleeReturnType(Collection $users): void
    {
        $_result = $users->min->getPrice();
                                                             \Psalm\Testing\assertType('float|null', $_result);
    }

    /**
     * average returns float|int|null.
     * @param Collection<int, Customer> $users
     */
    public function averageReturnType(Collection $users): void
    {
        $_result = $users->average->getKey();
                                                                 \Psalm\Testing\assertType('float|int|null', $_result);
    }

    /**
     * doesntContain returns bool.
     * @param Collection<int, Customer> $users
     */
    public function doesntContainReturnType(Collection $users): void
    {
        $_result = $users->doesntContain->trashed();
                                                       \Psalm\Testing\assertType('bool', $_result);
    }

    /**
     * hasSole returns bool.
     * @param Collection<int, Customer> $users
     */
    public function hasSoleReturnType(Collection $users): void
    {
        $_result = $users->hasSole->trashed();
                                                       \Psalm\Testing\assertType('bool', $_result);
    }

    /**
     * EloquentCollection partition outer bucket falls back to base Collection.
     * EloquentCollection::partition() calls parent::partition()->toBase().
     * @param EloquentCollection<int, Customer> $users
     */
    public function partitionEloquentReturnType(EloquentCollection $users): void
    {
        $_result = $users->partition->trashed();
                                                                                                     \Psalm\Testing\assertType('Collection<int, EloquentCollection<int, Customer>>', $_result);
    }

    /**
     * flatMap on LazyCollection preserves the LazyCollection type.
     * @param LazyCollection<int, Customer> $users
     */
    public function flatMapLazyCollectionReturnType(LazyCollection $users): void
    {
        $_result = $users->flatMap->getKey();
                                                                                   \Psalm\Testing\assertType('LazyCollection<array-key, mixed>', $_result);
    }

    /**
     * hasMany returns bool (boolean proxy, shares the BOOLEAN_METHODS path with contains/every).
     * @param Collection<int, Customer> $users
     */
    public function hasManyReturnType(Collection $users): void
    {
        $_result = $users->hasMany->trashed();
                                                       \Psalm\Testing\assertType('bool', $_result);
    }

    /**
     * percentage returns float|null — percentage() calls round() which always returns float.
     * Unlike avg/average which can return int via integer division, percentage never returns int.
     * @param Collection<int, Customer> $users
     */
    public function percentageReturnType(Collection $users): void
    {
        $_result = $users->percentage->getKey();
                                                             \Psalm\Testing\assertType('float|null', $_result);
    }

    /**
     * sortByDesc->method() chaining must not produce InvalidMethodCall.
     * Previously Psalm inferred int via @mixin TValue and failed on ->values() on int.
     * @param EloquentCollection<int, Customer> $members
     */
    public function sortByDescChaining(EloquentCollection $members): void
    {
        $_result = $members->sortByDesc->getKey();
                                                                                   
        $_result->values(); \Psalm\Testing\assertType('EloquentCollection<int, Customer>', $_result);
    }

    /**
     * A non-generic subclass takes its proxy from the vendor trait annotation (Laravel 13.31+: 3 params,
     * 12.27-13.30: 2 params, never resolved to the subclass's item type). Chaining a collection method after
     * the proxy call must still resolve to an Enumerable instead of `mixed` on every supported version.
     */
    public function subclassReceiverFallsBackToEnumerable(CustomerCollection $users): void
    {
        $_result = $users->each->getKey();
        $_count = $_result->count();
                                                     \Psalm\Testing\assertType('int', $_count);
    }

    /**
     * A proxy held in a variable takes the fallback path. The key of its TCollection is resolved through the
     * class ancestry, not read from slot 0 of the generic: `ValuesFirstCollection<Customer, string>` is keyed
     * by `string`.
     *
     * @param HigherOrderCollectionProxy<'each', Customer, ValuesFirstCollection<Customer, string>> $proxy
     */
    public function reorderedTemplatesKeyComesFromAncestry(HigherOrderCollectionProxy $proxy): void
    {
        $_result = $proxy->getKey();
                                                                               \Psalm\Testing\assertType('Enumerable<string, Customer>', $_result);
    }
}

?>
