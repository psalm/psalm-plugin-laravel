<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use function Psalm\Testing\assertType;

final class PropFetchLimitItem
{
    public int $n = 1;
}

final class PropFetchLimitOtherItem
{
    public string $n = '';
}

/**
 * Known limitation: a property fetch through the proxy wraps the item-level type Psalm computed for the fetch,
 * so the wrap is only as precise as that type (see HigherOrderCollectionProxyHandler::afterExpressionAnalysis()).
 */
final class HigherOrderProxyPropertyFetchItemTypeKnownLimitation
{
    /**
     * A union of collections is resolved per branch, but every branch gets the fetch's combined item type:
     * ideally `Collection<int, int>|LazyCollection<string, string>`.
     *
     * @param Collection<int, PropFetchLimitItem>|LazyCollection<string, PropFetchLimitOtherItem> $both
     */
    public function unionOfCollections($both): void
    {
        $_map = $both->map->n;
        $_max = $both->max->n;
        assertType('Collection<int, int|string>|LazyCollection<string, int|string>', $_map);
        assertType('int|null|string', $_max);
    }
}
?>
