--FILE--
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
        /** @psalm-check-type-exact $_byFloat = Collection<array-key, 'a'|'b'> */

        $_byKey = $keys->combine([true, false]);
        /** @psalm-check-type-exact $_byKey = Collection<array-key, bool> */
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
        /** @psalm-check-type-exact $_untyped = Collection<int, int> */

        $_typed = Collection::times(3, static fn (int $i): bool => $i > 1);
        /** @psalm-check-type-exact $_typed = Collection<int, bool> */

        $_lazy = LazyCollection::times(3, static fn ($i) => $i * 2);
        /** @psalm-check-type-exact $_lazy = LazyCollection<int, int> */
    }

    /**
     * `unwrap()` accepts any concrete collection and returns its array.
     *
     * @param Collection<string, int> $items
     */
    public function unwrapAcceptsConcreteCollections(Collection $items): void
    {
        $_fromCollection = Collection::unwrap($items);
        /** @psalm-check-type-exact $_fromCollection = array<string, int> */

        // Psalm can preserve the constructor's literal key and value.
        $_fromLiteral = Collection::unwrap(new Collection([1]));
        /** @psalm-trace $_fromLiteral */;

        $_fromArray = Collection::unwrap(['a' => true]);
        /** @psalm-check-type-exact $_fromArray = array<'a', true> */
    }
}
?>
--EXPECTF--
Trace on line %d: $_fromLiteral: array<%r(?:(?:`_\d+:)*int, (?:`_\d+:)*int|(?:`_\d+:)*0, (?:`_\d+:)*1)%r>
