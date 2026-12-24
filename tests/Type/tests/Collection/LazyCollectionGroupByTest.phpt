--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

final class LazyGroupItem
{
    public int $id = 1;

    public string $type = '';

    public function label(): string
    {
        return $this->type;
    }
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
    /** @psalm-check-type-exact $_field = LazyCollection<array-key, Collection<int, LazyGroupItem>>&static */

    $_callback = $items->groupBy(fn (LazyGroupItem $item): string => $item->type);
    /** @psalm-check-type-exact $_callback = LazyCollection<string, Collection<int, LazyGroupItem>>&static */

    $_preserved = $items->groupBy('type', true);
    /** @psalm-check-type-exact $_preserved = LazyCollection<array-key, Collection<string, LazyGroupItem>>&static */

    $_dynamic = $items->groupBy('type', $preserveKeys);
    /** @psalm-check-type-exact $_dynamic = LazyCollection<array-key, Collection<int|string, LazyGroupItem>>&static */

    $_nested = $items->groupBy(['type', 'id']);
    /** @psalm-check-type-exact $_nested = LazyCollection<array-key, Collection<array-key, mixed>>&static */

    $_subclass = $bag->groupBy('type');
    /** @psalm-check-type-exact $_subclass = LazyGroupBag<array-key, Collection<int, LazyGroupItem>>&static */
}

/**
 * @param LazyCollection<string, LazyGroupItem> $items
 * @param LazyGroupBag<string, LazyGroupItem> $bag
 */
function lazy_group_by_proxy(LazyCollection $items, LazyGroupBag $bag): void
{
    $_method = $items->groupBy->label();
    /** @psalm-check-type-exact $_method = LazyCollection<array-key, Collection<int, LazyGroupItem>> */

    $_subclass = $bag->groupBy->label();
    /** @psalm-check-type-exact $_subclass = LazyGroupBag<array-key, Collection<int, LazyGroupItem>> */
}
?>
--EXPECTF--
