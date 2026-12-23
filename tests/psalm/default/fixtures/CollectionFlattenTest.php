<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * flatten(1) preserves inner collection/array value types.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/617
 */
final class CollectionFlattenTest
{
    /** @param Collection<int, Collection<int, string>> $collection */
    public function flattenOneNestedCollection(Collection $collection): void
    {
        $_result = $collection->flatten(1);
                                                                          \Psalm\Testing\assertType('Collection<int, string>', $_result);
    }

    /** @param Collection<int, array<string, int>> $collection */
    public function flattenOneNestedArray(Collection $collection): void
    {
        $_result = $collection->flatten(1);
                                                                       \Psalm\Testing\assertType('Collection<int, int>', $_result);
    }

    /** @param Collection<string, list<string>> $collection */
    public function flattenOneNestedList(Collection $collection): void
    {
        $_result = $collection->flatten(1);
                                                                          \Psalm\Testing\assertType('Collection<int, string>', $_result);
    }

    /**
     * flatten(0) is equivalent to flatten(INF) in Laravel — defers to default.
     * @param Collection<string, int> $collection
     */
    public function flattenZeroDefersToDefault(Collection $collection): void
    {
        $_result = $collection->flatten(0);
                                                                         \Psalm\Testing\assertType('Collection<int, mixed>', $_result);
    }

    /**
     * flatten() with no argument (INF depth) falls through to default (mixed).
     * @param Collection<int, Collection<int, string>> $collection
     */
    public function flattenInfDepthReturnsMixed(Collection $collection): void
    {
        $_result = $collection->flatten();
                                                                         \Psalm\Testing\assertType('Collection<int, mixed>', $_result);
    }

    /** @param LazyCollection<int, Collection<int, string>> $collection */
    public function lazyCollectionFlattenOne(LazyCollection $collection): void
    {
        $_result = $collection->flatten(1);
                                                                              \Psalm\Testing\assertType('LazyCollection<int, string>', $_result);
    }

    /**
     * flatten(1) on a non-nested collection defers to Psalm's default (mixed).
     * @param Collection<int, string> $collection
     */
    public function flattenOneOnFlatCollection(Collection $collection): void
    {
        $_result = $collection->flatten(1);
                                                                         \Psalm\Testing\assertType('Collection<int, mixed>', $_result);
    }

    /**
     * flatten(2) is not handled — defers to Psalm's default.
     * @param Collection<int, Collection<int, Collection<int, string>>> $collection
     */
    public function flattenTwoDefersToDefault(Collection $collection): void
    {
        $_result = $collection->flatten(2);
                                                                         \Psalm\Testing\assertType('Collection<int, mixed>', $_result);
    }

    /**
     * collapse() is semantically equivalent to flatten(1).
     * @param Collection<int, Collection<int, string>> $collection
     */
    public function collapsePreservesInnerType(Collection $collection): void
    {
        $_result = $collection->collapse();
                                                                          \Psalm\Testing\assertType('Collection<int, string>', $_result);
    }

    /** @param Collection<int, array<string, int>> $collection */
    public function collapseNestedArray(Collection $collection): void
    {
        $_result = $collection->collapse();
                                                                       \Psalm\Testing\assertType('Collection<int, int>', $_result);
    }

    /** @param LazyCollection<int, Collection<int, string>> $collection */
    public function lazyCollectionCollapse(LazyCollection $collection): void
    {
        $_result = $collection->collapse();
                                                                              \Psalm\Testing\assertType('LazyCollection<int, string>', $_result);
    }

    /** @param Collection<int, array{name: string, age: int}> $collection */
    public function flattenOneKeyedArray(Collection $collection): void
    {
        $_result = $collection->flatten(1);
                                                                              \Psalm\Testing\assertType('Collection<int, int|string>', $_result);
    }

    /**
     * Union TValue defers to default — too complex to narrow.
     * @param Collection<int, Collection<int, string>|array<int, string>> $collection
     */
    public function flattenOneUnionTValueDefersToDefault(Collection $collection): void
    {
        $_result = $collection->flatten(1);
                                                                         \Psalm\Testing\assertType('Collection<int, mixed>', $_result);
    }

    /**
     * The issue's original use case: map-then-flatten(1).
     * @param Collection<int, array{category: string, items: list<string>}> $groups
     */
    public function mapThenFlatten(Collection $groups): void
    {
        $_result = $groups
            ->map(function (array $group): Collection {
                /** @var Collection<int, array{name: string, category: string}> */
                return collect($group['items'])->map(
                    fn(string $item): array => ['name' => $item, 'category' => $group['category']]
                );
            })
            ->flatten(1);
                                                                                                         \Psalm\Testing\assertType('Collection<int, array{name: string, category: string}>', $_result);
    }
}
?>
