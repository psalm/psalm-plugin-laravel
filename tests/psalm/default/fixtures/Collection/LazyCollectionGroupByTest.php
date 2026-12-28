<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

final class LazyGroupItem
{
    public int $id = 1;

    public string $type = '';
}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends LazyCollection<TKey, TValue>
 */
class LazyGroupBag extends LazyCollection {}

/**
 * LazyCollection::groupBy() runs `collect()->groupBy()`: the outer level is lazy, the groups are not.
 *
 * @param LazyCollection<string, LazyGroupItem> $items
 * @param LazyGroupBag<string, LazyGroupItem> $bag
 */
function lazy_group_by(LazyCollection $items, LazyGroupBag $bag, bool $preserveKeys): void
{
    $_field = $items->groupBy('type');

    $_callback = $items->groupBy(fn (LazyGroupItem $item): string => $item->type);
    assertType('LazyCollection<array-key, Collection<int, LazyGroupItem>>', $_field);

    $_preserved = $items->groupBy('type', true);
    assertType('LazyCollection<string, Collection<int, LazyGroupItem>>', $_callback);

    $_dynamic = $items->groupBy('type', $preserveKeys);
    assertType('LazyCollection<array-key, Collection<string, LazyGroupItem>>', $_preserved);

    $_nested = $items->groupBy(['type', 'id']);
    assertType('LazyCollection<array-key, Collection<int|string, LazyGroupItem>>', $_dynamic);

    $_subclass = $bag->groupBy('type');
    assertType('LazyCollection<array-key, Collection<array-key, mixed>>', $_nested);
    assertType('LazyGroupBag<array-key, Collection<int, LazyGroupItem>>', $_subclass);
}

/**
 * @param LazyCollection<string, LazyGroupItem> $items
 * @param LazyGroupBag<string, LazyGroupItem> $bag
 */
function lazy_group_by_proxy(LazyCollection $items, LazyGroupBag $bag): void
{
    $_int = $items->groupBy->id;

    $_string = $items->groupBy->type;
    assertType('LazyCollection<int, Collection<int, LazyGroupItem>>', $_int);

    $_subclass = $bag->groupBy->id;
    assertType('LazyCollection<array-key, Collection<int, LazyGroupItem>>', $_string);
    assertType('LazyGroupBag<int, Collection<int, LazyGroupItem>>', $_subclass);
}
?>
