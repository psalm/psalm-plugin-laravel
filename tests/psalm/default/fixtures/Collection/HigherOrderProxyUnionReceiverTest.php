<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

final class UnionProxyA
{
    public function onlyA(): int
    {
        return 1;
    }

    public function enabled(): bool
    {
        return true;
    }
}

final class UnionProxyB
{
    public function enabled(): bool
    {
        return false;
    }
}

final class UnionProxyModel extends Model
{
}

final class UnionProxyOtherProxy
{
    public function enabled(): string
    {
        return '';
    }
}

final class UnionProxyOther
{
    public function __construct(public UnionProxyOtherProxy $first) {}
}

/**
 * @template V
 * @template K of array-key
 * @extends Collection<K, V>
 */
final class UnionProxyReversed extends Collection
{
}

/**
 * @template K of array-key
 * @template Meta
 * @template V
 * @extends Collection<K, V>
 */
final class UnionProxyShifted extends Collection
{
}

/** @extends Collection<int, UnionProxyB> */
final class UnionProxyListB extends Collection
{
}

/**
 * A receiver that is a union of several collection types is resolved branch by branch through a
 * higher-order proxy: each collection atomic is typed with its own TKey/TValue/class and the results
 * are combined, so the union keeps what the proxied collection method adds (first/last add null).
 * A branch whose item type cannot be read (a non-generic subclass) makes the whole answer mixed.
 * The `$sole` proxy (Laravel 13.33+) is covered in HigherOrderSoleProxyTest.
 */
final class HigherOrderProxyUnionReceiverTest
{
    /**
     * @param Collection<int, UnionProxyA>|LazyCollection<int, UnionProxyB> $items
     */
    public function unionReceiver($items): void
    {
        // first() returns the item (or null), not the proxied method's result
        $_first = $items->first->enabled();
                                                                             

        $_onlyA = $items->first->onlyA(); \Psalm\Testing\assertType('UnionProxyA|UnionProxyB|null', $_first);
                                                                             

        $_each = $items->each->enabled(); \Psalm\Testing\assertType('UnionProxyA|UnionProxyB|null', $_onlyA);
                                                                                                             

        $_map = $items->map->enabled(); \Psalm\Testing\assertType('Collection<int, UnionProxyA>|LazyCollection<int, UnionProxyB>', $_each);
                                                                                              

        $_sum = $items->sum->enabled(); \Psalm\Testing\assertType('Collection<int, bool>|LazyCollection<int, bool>', $_map);
                                                        

        // a proxy the handler does not model declines: Psalm's own @mixin result stays
        $_unmodelled = $items->when->enabled(); \Psalm\Testing\assertType('float|int', $_sum);
                                                           \Psalm\Testing\assertType('bool', $_unmodelled);
    }

    /**
     * @param Collection<int, UnionProxyA>|LazyCollection<int, UnionProxyB> $items
     */
    public function unionLast($items): void
    {
        $_last = $items->last->enabled();
                                                                             \Psalm\Testing\assertType('UnionProxyA|UnionProxyB|null', $_last);
    }

    /**
     * @param Collection<int, UnionProxyA>|LazyCollection<string, UnionProxyB> $items
     */
    public function unionWithDifferingKeys($items): void
    {
        $_each = $items->each->enabled();
                                                                                                                

        $_map = $items->map->enabled(); \Psalm\Testing\assertType('Collection<int, UnionProxyA>|LazyCollection<string, UnionProxyB>', $_each);
                                                                                                  \Psalm\Testing\assertType('Collection<int, bool>|LazyCollection<string, bool>', $_map);
    }

    /**
     * A non-collection branch has its own proxy shape, so the receiver is not modelled: Psalm's
     * result for every branch stays.
     *
     * @param Collection<int, UnionProxyA>|LazyCollection<int, UnionProxyB>|UnionProxyOther $items
     */
    public function unionWithNonCollectionBranch($items): void
    {
        $_first = $items->first->enabled();
                                                             \Psalm\Testing\assertType('bool|string', $_first);
    }

    /**
     * @template T of Collection<int, UnionProxyA>
     * @param Collection<int, UnionProxyA>|LazyCollection<int, UnionProxyB>|T $items
     */
    public function unionWithTemplateBranch($items): void
    {
        $_first = $items->first->enabled();
                                                      \Psalm\Testing\assertType('bool', $_first);
    }

    /**
     * A subclass that reorders its templates is positionally unreadable, so the answer is mixed.
     *
     * @param Collection<int, UnionProxyA>|UnionProxyReversed<UnionProxyB, int> $items
     */
    public function unionWithReorderedTemplates($items): void
    {
        $_first = $items->first->enabled();
                                                      

        $_each = $items->each->enabled(); \Psalm\Testing\assertType('mixed', $_first);
                                                      \Psalm\Testing\assertType('mixed', $_each);
    }

    /**
     * Equal instantiated values do not prove which template slot feeds TKey/TValue: the branch
     * class's own declaration does.
     *
     * @param Collection<string, UnionProxyA>|UnionProxyReversed<string, string> $items
     */
    public function unionWithReorderedTemplatesOfEqualValues($items): void
    {
        $_each = $items->each->enabled();
                                                      \Psalm\Testing\assertType('mixed', $_each);
    }

    /**
     * A subclass with an extra template is not a plain two-slot collection, even when a slot
     * happens to equal the projected item type.
     *
     * @param Collection<int, UnionProxyA>|UnionProxyShifted<string, UnionProxyB, UnionProxyB> $items
     */
    public function unionWithExtraTemplate($items): void
    {
        $_each = $items->each->enabled();
                                                      \Psalm\Testing\assertType('mixed', $_each);
    }

    /**
     * @param Collection<int, UnionProxyA>|EloquentCollection<int, UnionProxyModel> $items
     */
    public function unionWithEloquentCollection($items): void
    {
        $_first = $items->first->getKey();
                                                                                  \Psalm\Testing\assertType('UnionProxyA|UnionProxyModel|null', $_first);
    }

    /**
     * A non-generic subclass branch (a named object) counts as a collection too, and its item type
     * is not readable from the type, so the answer is mixed instead of the raw mixin result.
     *
     * @param Collection<int, UnionProxyA>|UnionProxyListB $items
     */
    public function unionWithNonGenericSubclass($items): void
    {
        $_enabled = $items->first->enabled();
                                                        

        $_onlyA = $items->first->onlyA(); \Psalm\Testing\assertType('mixed', $_enabled);
                                                      

        $_each = $items->each->enabled(); \Psalm\Testing\assertType('mixed', $_onlyA);
                                                      \Psalm\Testing\assertType('mixed', $_each);
    }
}
?>
