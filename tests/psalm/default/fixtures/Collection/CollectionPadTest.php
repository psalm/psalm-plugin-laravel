<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

/** @extends Collection<string, int> */
final class PadCustomCollection extends Collection {}

/**
 * pad() delegates to array_pad(): string keys are kept and int keys are renumbered,
 * so the key type widens to `TKey|int` instead of Laravel's docblock `int`.
 */
final class CollectionPadTest
{
    /** @param Collection<string, int> $items */
    public function stringKeysAreKept(Collection $items): void
    {
        $_padded = $items->pad(5, 0);
                                                                             

        $_mixed = $items->pad(5, 'x'); \Psalm\Testing\assertType('Collection<int|string, int>', $_padded);
                                                                                 \Psalm\Testing\assertType('Collection<int|string, \'x\'|int>', $_mixed);
    }

    /** @param Collection<int, string> $list */
    public function listStaysIntKeyed(Collection $list): void
    {
        $_padded = $list->pad(5, null);
                                                                               \Psalm\Testing\assertType('Collection<int, null|string>', $_padded);
    }

    /** @param LazyCollection<string, int> $items */
    public function lazyCollectionKeepsStringKeys(LazyCollection $items): void
    {
        $_padded = $items->pad(5, 0);
                                                                                  \Psalm\Testing\assertType('LazyCollection<int|string, int>', $_padded);
    }

    /** @param Enumerable<string, int> $items */
    public function enumerableInterface(Enumerable $items): void
    {
        $_padded = $items->pad(5, 0);
                                                                              \Psalm\Testing\assertType('Enumerable<int|string, int>', $_padded);
    }

    public function customCollectionSubclass(PadCustomCollection $items): void
    {
        $_padded = $items->pad(5, 0);
                                                                      \Psalm\Testing\assertType('PadCustomCollection', $_padded);
    }
}
?>
