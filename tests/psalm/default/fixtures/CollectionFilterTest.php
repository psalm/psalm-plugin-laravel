<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * filter() without callback removes null/false and narrows string/array.
 * filter(callable) narrows through the same predicate matcher as where(callable);
 * matcher shapes are covered in CollectionWhereCallbackTest.phpt.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/441
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1648
 */
final class CollectionFilterTest
{
    /** @param Collection<int, string|null> $collection */
    public function filterRemovesNull(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                      \Psalm\Testing\assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    /** @param Collection<int, string|false> $collection */
    public function filterRemovesFalse(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                      \Psalm\Testing\assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    /** @param Collection<int, string|null|false> $collection */
    public function filterRemovesNullAndFalse(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                      \Psalm\Testing\assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    /**
     * Null-check callback removes null through the shared predicate matcher.
     * @param Collection<int, string|null> $collection
     */
    public function filterWithNullCheckCallbackNarrows(Collection $collection): void
    {
        $_result = $collection->filter(fn (string|null $item) => $item !== null);
                                                                          \Psalm\Testing\assertType('Collection<int, string>', $_result);
    }

    /** @param Collection<int, Countable> $items */
    public function filterWithInstanceofCallbackNarrows(Collection $items): void
    {
        $_result = $items->filter(static fn (Countable $x): bool => $x instanceof Stringable);
                                                                                        \Psalm\Testing\assertType('Collection<int, Countable&Stringable>', $_result);
    }

    /** @param LazyCollection<int, Countable> $items */
    public function lazyCollectionFilterWithInstanceofCallbackNarrows(LazyCollection $items): void
    {
        $_result = $items->filter(static fn (Countable $x): bool => $x instanceof Stringable);
                                                                                            \Psalm\Testing\assertType('LazyCollection<int, Countable&Stringable>', $_result);
    }

    /**
     * Opaque predicate body: handler declines, Psalm's default return stands.
     * @param Collection<int, string|null> $collection
     */
    public function filterWithOpaqueCallbackDoesNotNarrow(Collection $collection): void
    {
        $_result = $collection->filter(fn (?string $item): bool => $item !== null && strlen($item) > 3);
                                                                               \Psalm\Testing\assertType('Collection<int, null|string>', $_result);
    }

    /**
     * Two-param (value, key) callbacks are opaque: the predicate may depend on the key.
     * @param Collection<int, string|null> $collection
     */
    public function filterWithKeyParamCallbackDoesNotNarrow(Collection $collection): void
    {
        $_result = $collection->filter(fn (?string $item, int $_key): bool => $item !== null);
                                                                               \Psalm\Testing\assertType('Collection<int, null|string>', $_result);
    }

    /**
     * The original issue's use case: map() producing nullable, then filter().
     * @param Collection<int, string> $collection
     */
    public function mapThenFilter(Collection $collection): void
    {
        $_filtered = $collection
            ->map(fn (string $item): ?string => strlen($item) > 3 ? $item : null)
            ->filter();
                                                                                      \Psalm\Testing\assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    /** @param LazyCollection<int, string|null> $collection */
    public function lazyCollectionFilterRemovesNull(LazyCollection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                          \Psalm\Testing\assertType('LazyCollection<int, non-falsy-string>', $_filtered);
    }

    /**
     * string narrows to non-falsy-string (array_filter removes "" and "0").
     * @param Collection<int, string> $collection
     */
    public function filterNarrowsStringToNonEmpty(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                      \Psalm\Testing\assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    /**
     * array narrows to non-empty-array (array_filter removes []).
     * @param Collection<int, array<string, int>> $collection
     */
    public function filterNarrowsArrayToNonEmpty(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                                  \Psalm\Testing\assertType('Collection<int, non-empty-array<string, int>>', $_filtered);
    }

    /**
     * non-empty-string narrows to non-falsy-string: it still admits "0", which filter() removes.
     * @param Collection<int, non-empty-string|null> $collection
     */
    public function filterNarrowsNonEmptyStringToNonFalsy(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                      \Psalm\Testing\assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    /**
     * int is NOT narrowed (no non-zero-int atomic type in Psalm).
     * @param Collection<int, int|null> $collection
     */
    public function filterDoesNotNarrowInt(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                         \Psalm\Testing\assertType('Collection<int, int>', $_filtered);
    }

    /**
     * Eloquent Collection extends Support Collection, so the handler fires for it too.
     * TModel is constrained to Model, so null isn't valid here — but the handler still
     * works for narrowing other falsy types or leaving the type unchanged.
     * @param \Illuminate\Database\Eloquent\Collection<int, \Illuminate\Database\Eloquent\Model> $collection
     */
    public function eloquentCollectionFilterPassesThrough(\Illuminate\Database\Eloquent\Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                                                                                       \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\Illuminate\\Database\\Eloquent\\Model>', $_filtered);
    }

    /**
     * filter(null) behaves identically to filter() in Laravel.
     * @param Collection<int, string|null> $collection
     */
    public function filterWithExplicitNullNarrows(Collection $collection): void
    {
        $_filtered = $collection->filter(null);
                                                                                      \Psalm\Testing\assertType('Collection<int, non-falsy-string>', $_filtered);
    }

    /**
     * float is NOT narrowed (same reasoning as int — no non-zero-float type).
     * @param Collection<int, float|null> $collection
     */
    public function filterDoesNotNarrowFloat(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                           \Psalm\Testing\assertType('Collection<int, float>', $_filtered);
    }

    /**
     * When TValue has nothing to narrow, handler defers to Psalm's default.
     * @param Collection<int, int> $collection
     */
    public function filterWithNothingToNarrow(Collection $collection): void
    {
        $_filtered = $collection->filter();
                                                                         \Psalm\Testing\assertType('Collection<int, int>', $_filtered);
    }
}
?>
