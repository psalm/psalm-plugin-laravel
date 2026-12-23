<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Small return-type fixes on `combine()` and `unwrap()`. The `$sole` proxy (Laravel 13.33+) is
 * covered in HigherOrderSoleProxyTest.
 * `times()` is covered for contextual typing of untyped callbacks.
 */
final class CollectionFactoryAndCombineTypesTest
{
    /**
     * Combined keys come from this collection's values, which can be any type; only array-key
     * values are valid keys at runtime.
     *
     * @param Collection<int, float> $floats
     * @param Collection<int, int|string> $keys
     */
    public function combineUsesArrayKey(Collection $floats, Collection $keys): void
    {
        $_byFloat = $floats->combine(['a', 'b']);
                                                                                 

        $_byKey = $keys->combine([true, false]); \Psalm\Testing\assertType('Collection<array-key, \'a\'|\'b\'>', $_byFloat);
                                                                             \Psalm\Testing\assertType('Collection<array-key, bool>', $_byKey);
    }

    /**
     * `times()` keeps Laravel's reflected signature: an untyped callback gets its `int`
     * parameter from `callable(int): TTimesValue`. A conditional return that mentions
     * `$callback` loses that contextual typing (the closure then reports
     * MissingClosureParamType and the result degrades to `Collection<int, mixed>`).
     */
    public function timesUntypedCallback(): void
    {
        $_untyped = Collection::times(3, static fn ($i) => $i * 2);
                                                                       

        $_typed = Collection::times(3, static fn (int $i): bool => $i > 1); \Psalm\Testing\assertType('Collection<int, int>', $_untyped);
                                                                      

        $_lazy = LazyCollection::times(3, static fn ($i) => $i * 2); \Psalm\Testing\assertType('Collection<int, bool>', $_typed);
                                                                         \Psalm\Testing\assertType('LazyCollection<int, int>', $_lazy);
    }

    /**
     * `unwrap()` accepts any concrete collection and returns its array.
     *
     * @param Collection<string, int> $items
     */
    public function unwrapAcceptsConcreteCollections(Collection $items): void
    {
        $_fromCollection = Collection::unwrap($items);
                                                                            

        // Psalm can preserve the constructor's literal key and value.
        $_fromLiteral = Collection::unwrap(new Collection([1])); \Psalm\Testing\assertType('array<string, int>', $_fromCollection);
                                                                   \Psalm\Testing\assertType('array<0, 1>', $_fromLiteral);;

        $_fromArray = Collection::unwrap(['a' => true]);
                                                                      \Psalm\Testing\assertType('array<\'a\', true>', $_fromArray);
    }
}
?>
