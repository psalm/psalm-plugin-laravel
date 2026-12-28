<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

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
 * sum() starts its accumulator at int 0 and adds with `+`, so an empty collection yields int 0
 * whatever the item type: only an int-returning source narrows to int.
 */
final class CollectionSumTest
{
    /** @param Collection<int, int> $ints */
    public function noCallbackInts(Collection $ints): void
    {
        $_sum = $ints->sum();
        assertType('int', $_sum);
    }

    /** @param Collection<int, float> $floats */
    public function noCallbackFloatsMayBeEmptyZero(Collection $floats): void
    {
        $_sum = $floats->sum();
        assertType('float|int', $_sum);
    }

    /** @param Collection<int, SumItem> $items */
    public function callbackReturnTypes(Collection $items): void
    {
        $_int = $items->sum(fn (SumItem $item): int => $item->quantity);
        assertType('int', $_int);

        $_float = $items->sum(fn (SumItem $item): float => $item->price);
        assertType('float|int', $_float);

        $_string = $items->sum('price');
        assertType('float|int', $_string);
    }

    /**
     * `0 + '1.5'` is 1.5 at runtime, so a numeric-string callback result is a valid addend.
     *
     * @param Collection<int, SumItem> $items
     */
    public function numericStringCallback(Collection $items): void
    {
        $_sum = $items->sum(fn (SumItem $item): string => $item->weight);
        assertType('float|int', $_sum);
    }

    /** @param Collection<int, SumItem> $items */
    public function untypedClosureStillBindsItem(Collection $items): void
    {
        $_sum = $items->sum(fn ($item) => $item->quantity);
        assertType('int', $_sum);
    }

    /** @param Collection<int, SumItem> $items */
    public function untypedClosureParamIsInferred(Collection $items): void
    {
        $items->sum(function ($item) {
            assertType('SumItem', $item);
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
        assertType('int', $_ints);

        $_int = $items->sum(fn (SumItem $item): int => $item->quantity);
        assertType('int', $_int);

        $_lazyFloat = $items->sum(fn (SumItem $item): float => $item->price);
        assertType('float|int', $_lazyFloat);

        $_lazyField = $items->sum('price');
        assertType('float|int', $_lazyField);
    }

    /**
     * A null or bool addend keeps the int accumulator int; a float keeps it int|float.
     *
     * @param Collection<int, SumItem> $items
     */
    public function nullAndBoolCallbacks(Collection $items): void
    {
        $_null = $items->sum(fn (): null => null);
        assertType('int', $_null);

        $_nullableInt = $items->sum(fn (SumItem $item): ?int => $item->stock);
        assertType('int', $_nullableInt);

        $_bool = $items->sum(fn (): bool => true);
        assertType('int', $_bool);

        $_nullableFloat = $items->sum(fn (SumItem $item): ?float => $item->tax);
        assertType('float|int', $_nullableFloat);
    }

    /** @param Collection<int, SumItem> $items */
    public function nonNumericStringCallbackIsReported(Collection $items): void
    {
        $items->sum(fn (): string => 'abc'); // error: InvalidScalarArgument "):(bool|float|int|null|numeric-string)|null|string, but Closure[pure]():'abc' provided"
    }

    /** @param EloquentCollection<int, SumPart> $parts */
    public function eloquentCollection(EloquentCollection $parts): void
    {
        $_bare = $parts->sum();
        assertType('float|int', $_bare);

        $_field = $parts->sum('price');
        assertType('float|int', $_field);

        $_callback = $parts->sum(fn (SumPart $_part): int => 1);
        assertType('int', $_callback);
    }

    public function collectionSubclass(SumInts $ints): void
    {
        $_bare = $ints->sum();
        assertType('int', $_bare);

        $_field = $ints->sum('price');
        assertType('float|int', $_field);

        $_callback = $ints->sum(fn (int $item): int => $item);
        assertType('int', $_callback);
    }

    public function lazyCollectionSubclass(SumLazyInts $ints): void
    {
        $_bare = $ints->sum();
        assertType('int', $_bare);

        $_field = $ints->sum('price');
        assertType('float|int', $_field);

        $_callback = $ints->sum(fn (int $item): int => $item);
        assertType('int', $_callback);
    }

    /** @param ReorderedSum<int, string> $ints */
    public function reorderedTemplates(ReorderedSum $ints): void
    {
        $_bare = $ints->sum();
        assertType('int', $_bare);

        $_field = $ints->sum('price');
        assertType('float|int', $_field);

        $_callback = $ints->sum(fn (int $item): int => $item);
        assertType('int', $_callback);
    }

    public function nonGenericSubclass(NonGenericSumParts $parts): void
    {
        $_bare = $parts->sum();
        assertType('float|int', $_bare);

        $_field = $parts->sum('price');
        assertType('float|int', $_field);

        $_callback = $parts->sum(fn (): int => 1);
        assertType('int', $_callback);
    }
}
?>
