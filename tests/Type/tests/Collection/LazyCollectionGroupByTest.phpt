--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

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
    /** @psalm-check-type-exact $_field = LazyCollection<array-key, Collection<int, LazyGroupItem>> */

    $_callback = $items->groupBy(fn (LazyGroupItem $item): string => $item->type);
    /** @psalm-check-type-exact $_callback = LazyCollection<string, Collection<int, LazyGroupItem>> */

    $_preserved = $items->groupBy('type', true);
    /** @psalm-check-type-exact $_preserved = LazyCollection<array-key, Collection<string, LazyGroupItem>> */

    $_dynamic = $items->groupBy('type', $preserveKeys);
    /** @psalm-check-type-exact $_dynamic = LazyCollection<array-key, Collection<int|string, LazyGroupItem>> */

    $_nested = $items->groupBy(['type', 'id']);
    /** @psalm-check-type-exact $_nested = LazyCollection<array-key, Collection<array-key, mixed>> */

    $_subclass = $bag->groupBy('type');
    /** @psalm-check-type-exact $_subclass = LazyGroupBag<array-key, Collection<int, LazyGroupItem>> */
}

/**
 * @param LazyCollection<string, LazyGroupItem> $items
 * @param LazyGroupBag<string, LazyGroupItem> $bag
 */
function lazy_group_by_proxy(LazyCollection $items, LazyGroupBag $bag): void
{
    $_int = $items->groupBy->id;
    /** @psalm-check-type-exact $_int = LazyCollection<int, Collection<int, LazyGroupItem>> */

    $_string = $items->groupBy->type;
    /** @psalm-check-type-exact $_string = LazyCollection<array-key, Collection<int, LazyGroupItem>> */

    $_subclass = $bag->groupBy->id;
    /** @psalm-check-type-exact $_subclass = LazyGroupBag<int, Collection<int, LazyGroupItem>> */
}
?>
--EXPECTF--
