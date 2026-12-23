<?php
// psalm-tester: requires enum Psalm\Internal\Type\TypeArgumentProjection
declare(strict_types=1);

namespace App\Sandbox\StarProjectionCollection;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Collection handlers answer a collection over the receiver's type arguments. Built from the bare
 * arguments, a `*` became its bound and the answer accepted writes the receiver rejects (#2380). A `*`
 * stays exactly where the receiver's own argument passes through; a slot the handler computes is a
 * known type, even when it equals the bound (`mixed`, `array-key`).
 *
 * Skipped on a Psalm without star projections.
 */

/**
 * @template TValue
 * @template TKey of array-key
 * @extends Collection<TKey, TValue>
 */
final class KeyLast extends Collection {}

/**
 * @template TKey of array-key
 * @template TValue
 * @template TMeta
 * @extends Collection<TKey, TValue>
 */
final class WithMeta extends Collection {}

/** @param Collection<array-key, Customer> $_collection */
function takes_array_key_collection(Collection $_collection): void {}

/** @param Collection<int, Collection<array-key, Customer>> $_collection */
function takes_partitioned(Collection $_collection): void {}

/**
 * `filter()` / `whereNotNull()` narrow the value and hand the key through.
 *
 * @param Collection<*, Customer|null> $collection
 * @param Collection<array-key, Vehicle|null>|Collection<*, Customer|null> $union
 * @param Collection<*, Customer|null>|null $nullable
 */
function narrowing(Collection $collection, Collection $union, ?Collection $nullable): void
{
    $_filter = $collection->filter(static fn (?Customer $customer): bool => $customer !== null);
                                                                     

    $_notNull = $collection->whereNotNull(); \Psalm\Testing\assertType('Collection<*, Customer>', $_filter);
                                                                      

    $_lateStatic = $collection->reverse()->whereNotNull(); \Psalm\Testing\assertType('Collection<*, Customer>', $_notNull);
                                                                         

    // The provider answers per atomic: the `*` branch is found by its own arguments, not as the first of its class.
    $_union = $union->whereNotNull(); \Psalm\Testing\assertType('Collection<*, Customer>', $_lateStatic);
                                                                                                   

    $_nullsafe = $nullable?->whereNotNull(); \Psalm\Testing\assertType('Collection<*, Customer>|Collection<array-key, Vehicle>', $_union);
                                                                             \Psalm\Testing\assertType('Collection<*, Customer>|null', $_nullsafe);
}

/**
 * @param Collection<*, Customer> $starKey
 * @param Collection<int, *> $starValue
 */
function higher_order_proxy(Collection $starKey, Collection $starValue): void
{
    $_each = $starKey->each->touch();
                                                                   

    $_filter = $starKey->filter->isDirty(); \Psalm\Testing\assertType('Collection<*, Customer>', $_each);
                                                                     

    $_fetched = $starKey->filter->id; \Psalm\Testing\assertType('Collection<*, Customer>', $_filter);
                                                                      

    // The outer collection is new; the buckets are the receiver's collection and carry its `*`.
    $_partition = $starKey->partition->isDirty(); \Psalm\Testing\assertType('Collection<*, Customer>', $_fetched);
                                                                                         

    $_map = $starKey->map->isDirty(); \Psalm\Testing\assertType('Collection<int, Collection<*, Customer>>', $_partition);
                                                              

    $_keyBy = $starKey->keyBy->getKey(); \Psalm\Testing\assertType('Collection<*, bool>', $_map);
                                                                            

    $_valueFilter = $starValue->filter->isDirty(); \Psalm\Testing\assertType('Collection<array-key, Customer>', $_keyBy);
                                                                     

    $_valuePartition = $starValue->partition->isDirty(); \Psalm\Testing\assertType('Collection<int, *>', $_valueFilter);
                                                                                         

    $_valueGroupBy = $starValue->groupBy->isDirty(); \Psalm\Testing\assertType('Collection<int, Collection<int, *>>', $_valuePartition);
                                                                                             

    $_valueKeyBy = $starValue->keyBy->isDirty(); \Psalm\Testing\assertType('Collection<array-key, Collection<int, *>>', $_valueGroupBy);
                                                                          

    $_valueMap = $starValue->map->isDirty(); \Psalm\Testing\assertType('Collection<array-key, *>', $_valueKeyBy);
                                                                       \Psalm\Testing\assertType('Collection<int, mixed>', $_valueMap);
}

/**
 * A `*` stays in its slot of the receiver's own class; another class or arity answers a new object, and so does an
 * answer that recomputes a slot of a class whose layout is not proven `<TKey, TValue>`.
 *
 * @param EloquentCollection<*, Customer> $eloquent
 * @param KeyLast<Customer, *> $keyLast
 * @param KeyLast<*, int> $valueFirst
 * @param WithMeta<*, Customer, string> $withMeta
 * @param Collection<*, Customer>|EloquentCollection<int, Customer> $union
 */
function receiver_matrix(
    EloquentCollection $eloquent,
    KeyLast $keyLast,
    KeyLast $valueFirst,
    WithMeta $withMeta,
    Collection $union,
): void {
    $_filter = $eloquent->filter->isDirty();
                                                                             

    $_partition = $eloquent->partition->isDirty(); \Psalm\Testing\assertType('EloquentCollection<*, Customer>', $_filter);
                                                                                                 

    $_map = $eloquent->map->isDirty(); \Psalm\Testing\assertType('Collection<int, EloquentCollection<*, Customer>>', $_partition);
                                                                      

    $_keyLast = $keyLast->filter->isDirty(); \Psalm\Testing\assertType('Collection<array-key, bool>', $_map);
                                                                   

    $_keyLastKeyBy = $keyLast->keyBy->getKey(); \Psalm\Testing\assertType('KeyLast<Customer, *>', $_keyLast);
                                                                                 

    $_valueFirstMap = $valueFirst->map->isDirty(); \Psalm\Testing\assertType('KeyLast<array-key, array-key>', $_keyLastKeyBy);
                                                                          

    $_withMeta = $withMeta->filter->isDirty(); \Psalm\Testing\assertType('KeyLast<mixed, mixed>', $_valueFirstMap);
                                                                             

    $_union = $union->filter->isDirty(); \Psalm\Testing\assertType('WithMeta<array-key, Customer>', $_withMeta);
                                                                                                       \Psalm\Testing\assertType('Collection<*, Customer>|EloquentCollection<int, Customer>', $_union);
}

/**
 * The `MixedArgumentTypeCoercion` on both calls is Psalm's (the `mixed`-returning closure against a callable
 * union parameter that mentions a `*` template), not the handler's. Before Psalm 7.43 it was
 * `InvalidArgument ... expects never`.
 *
 * @param Collection<int, *> $collection
 */
function direct_key_by_and_group_by(Collection $collection): void
{
    $_keyBy = $collection->keyBy(static fn (mixed $item): mixed => $item); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::keyBy expects array<array-key, mixed>|callable[impure](mixed, int):(UnitEnum|array-key)|string, but parent type Closure[pure](mixed):mixed provided"
                                                                     

    $_groupBy = $collection->groupBy(static fn (mixed $item): mixed => $item); \Psalm\Testing\assertType('Collection<array-key, *>', $_keyBy); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::groupBy expects array<array-key, mixed>|callable[impure](mixed, int):(Stringable[impure]|UnitEnum|array-key)|string, but parent type Closure[pure](mixed):mixed provided"
                                                                                         \Psalm\Testing\assertType('Collection<array-key, Collection<int, *>>', $_groupBy);
}

/**
 * @param Collection<*, Customer|null> $nullable
 * @param Collection<*, Customer> $collection
 */
function star_writes_are_rejected(Collection $nullable, Collection $collection): void
{
    takes_array_key_collection($nullable->whereNotNull()); // error: ArgumentTypeCoercion "Argument 1 of App\Sandbox\StarProjectionCollection\takes_array_key_collection expects Illuminate\Support\Collection<array-key, App\Models\Customer>, but parent type Illuminate\Support\Collection<*, App\Models\Customer> provided"
    takes_array_key_collection($collection->each->touch()); // error: ArgumentTypeCoercion "Argument 1 of App\Sandbox\StarProjectionCollection\takes_array_key_collection expects Illuminate\Support\Collection<array-key, App\Models\Customer>, but parent type Illuminate\Support\Collection<*, App\Models\Customer> provided"
    takes_partitioned($collection->partition->isDirty()); // error: ArgumentTypeCoercion "Argument 1 of App\Sandbox\StarProjectionCollection\takes_partitioned expects Illuminate\Support\Collection<int, Illuminate\Support\Collection<array-key, App\Models\Customer>>, but parent type Illuminate\Support\Collection<int, Illuminate\Support\Collection<*, App\Models\Customer>> provided"
    takes_array_key_collection($collection->partition->isDirty()->firstOrFail()); // error: ArgumentTypeCoercion "Argument 1 of App\Sandbox\StarProjectionCollection\takes_array_key_collection expects Illuminate\Support\Collection<array-key, App\Models\Customer>, but parent type Illuminate\Support\Collection<*, App\Models\Customer> provided"
}
