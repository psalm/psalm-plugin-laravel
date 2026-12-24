--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

final class SumItem
{
    public int $quantity = 1;

    public float $price = 1.5;

    public ?int $stock = null;

    public ?float $tax = null;

    /** @var numeric-string */
    public string $weight = '1.5';
}

final class SumPart extends Model {}

/** @extends Collection<int, int> */
final class SumInts extends Collection {}

/** @extends LazyCollection<int, int> */
final class SumLazyInts extends LazyCollection {}

/**
 * @template TValue
 * @template TKey of array-key
 * @extends Collection<TKey, TValue>
 */
class ReorderedSum extends Collection {}

/** @extends EloquentCollection<int, SumPart> */
final class NonGenericSumParts extends EloquentCollection {}

/**
 * `@psalm-check-type-exact` cannot tell `float` from `float|int` (int is float-compatible), so the
 * float-sensitive results are pinned with `@psalm-trace`.
 *
 * sum() starts its accumulator at int 0 and adds with `+`, so an empty collection yields int 0
 * whatever the item type: only an int-returning source narrows to int.
 */
final class CollectionSumTest
{
    /** @param Collection<int, int> $ints */
    public function noCallbackInts(Collection $ints): void
    {
        $_sum = $ints->sum();
        /** @psalm-check-type-exact $_sum = int */
    }

    /** @param Collection<int, float> $floats */
    public function noCallbackFloatsMayBeEmptyZero(Collection $floats): void
    {
        $_sum = $floats->sum();
        /** @psalm-trace $_sum */
    }

    /** @param Collection<int, SumItem> $items */
    public function callbackReturnTypes(Collection $items): void
    {
        $_int = $items->sum(fn (SumItem $item): int => $item->quantity);
        /** @psalm-check-type-exact $_int = int */

        $_float = $items->sum(fn (SumItem $item): float => $item->price);
        /** @psalm-trace $_float */

        $_string = $items->sum('price');
        /** @psalm-trace $_string */
    }

    /**
     * `0 + '1.5'` is 1.5 at runtime, so a numeric-string callback result is a valid addend.
     *
     * @param Collection<int, SumItem> $items
     */
    public function numericStringCallback(Collection $items): void
    {
        $_sum = $items->sum(fn (SumItem $item): string => $item->weight);
        /** @psalm-trace $_sum */
    }

    /** @param Collection<int, SumItem> $items */
    public function untypedClosureStillBindsItem(Collection $items): void
    {
        $_sum = $items->sum(fn ($item) => $item->quantity);
        /** @psalm-check-type-exact $_sum = int */
    }

    /** @param Collection<int, SumItem> $items */
    public function untypedClosureParamIsInferred(Collection $items): void
    {
        $items->sum(function ($item) {
            /** @psalm-check-type-exact $item = SumItem */
            return $item->quantity;
        });
    }

    /**
     * @param LazyCollection<int, int> $ints
     * @param LazyCollection<int, SumItem> $items
     */
    public function lazyCollection(LazyCollection $ints, LazyCollection $items): void
    {
        $_ints = $ints->sum();
        /** @psalm-check-type-exact $_ints = int */

        $_int = $items->sum(fn (SumItem $item): int => $item->quantity);
        /** @psalm-check-type-exact $_int = int */

        $_lazyFloat = $items->sum(fn (SumItem $item): float => $item->price);
        /** @psalm-trace $_lazyFloat */

        $_lazyField = $items->sum('price');
        /** @psalm-trace $_lazyField */
    }

    /**
     * A null or bool addend keeps the int accumulator int; a float keeps it int|float.
     *
     * @param Collection<int, SumItem> $items
     */
    public function nullAndBoolCallbacks(Collection $items): void
    {
        $_null = $items->sum(fn (): null => null);
        /** @psalm-check-type-exact $_null = int */

        $_nullableInt = $items->sum(fn (SumItem $item): ?int => $item->stock);
        /** @psalm-check-type-exact $_nullableInt = int */

        $_bool = $items->sum(fn (): bool => true);
        /** @psalm-trace $_bool */

        $_nullableFloat = $items->sum(fn (SumItem $item): ?float => $item->tax);
        /** @psalm-trace $_nullableFloat */
    }

    /** @param Collection<int, SumItem> $items */
    public function nonNumericStringCallbackIsReported(Collection $items): void
    {
        $items->sum(fn (): string => 'abc');
    }

    /** @param EloquentCollection<int, SumPart> $parts */
    public function eloquentCollection(EloquentCollection $parts): void
    {
        $_bare = $parts->sum();
        /** @psalm-trace $_bare */

        $_field = $parts->sum('price');
        /** @psalm-trace $_field */

        $_callback = $parts->sum(fn (SumPart $_part): int => 1);
        /** @psalm-check-type-exact $_callback = int */
    }

    public function collectionSubclass(SumInts $ints): void
    {
        $_bare = $ints->sum();
        /** @psalm-check-type-exact $_bare = int */

        $_field = $ints->sum('price');
        /** @psalm-trace $_field */

        $_callback = $ints->sum(fn (int $item): int => $item);
        /** @psalm-check-type-exact $_callback = int */
    }

    public function lazyCollectionSubclass(SumLazyInts $ints): void
    {
        $_bare = $ints->sum();
        /** @psalm-check-type-exact $_bare = int */

        $_field = $ints->sum('price');
        /** @psalm-trace $_field */

        $_callback = $ints->sum(fn (int $item): int => $item);
        /** @psalm-check-type-exact $_callback = int */
    }

    /** @param ReorderedSum<int, string> $ints */
    public function reorderedTemplates(ReorderedSum $ints): void
    {
        $_bare = $ints->sum();
        /** @psalm-check-type-exact $_bare = int */

        $_field = $ints->sum('price');
        /** @psalm-trace $_field */

        $_callback = $ints->sum(fn (int $item): int => $item);
        /** @psalm-check-type-exact $_callback = int */
    }

    public function nonGenericSubclass(NonGenericSumParts $parts): void
    {
        $_bare = $parts->sum();
        /** @psalm-trace $_bare */

        $_field = $parts->sum('price');
        /** @psalm-trace $_field */

        $_callback = $parts->sum(fn (): int => 1);
        /** @psalm-check-type-exact $_callback = int */
    }
}
?>
--EXPECTF--
Trace on line %d: $_sum: float|int
Trace on line %d: $_float: float|int
Trace on line %d: $_string: float|int
Trace on line %d: $_sum: float|int
Trace on line %d: $_lazyFloat: float|int
Trace on line %d: $_lazyField: float|int
Trace on line %d: $_bool: float|int
Trace on line %d: $_nullableFloat: float|int
InvalidArgument on line %d: %A
Trace on line %d: $_bare: float|int
Trace on line %d: $_field: float|int
Trace on line %d: $_field: float|int
Trace on line %d: $_field: float|int
Trace on line %d: $_field: float|int
Trace on line %d: $_bare: float|int
Trace on line %d: $_field: float|int
