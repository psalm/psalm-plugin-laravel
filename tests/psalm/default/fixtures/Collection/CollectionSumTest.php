<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

final class SumItem
{
    public int $quantity = 1;

    public float $price = 1.5;

    /** @var numeric-string */
    public string $weight = '1.5';
}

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
}
?>
