<?php declare(strict_types=1);

namespace App\Sandbox\GroupByNestedSelectorsKnownLimitation;

use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

final class Row
{
    public string $type = '';
}

/**
 * @template TKey of string
 * @template TValue of Row
 * @extends Collection<TKey, TValue>
 */
class BoundedRows extends Collection {}

/**
 * Known limitations of CollectionGroupByKeyByHandler.
 *
 * The levels are rebuilt as the receiver class without checking its template bounds, like the stub's `static<...>`:
 * `TKey of string` gets `array-key` and `int` keys, `TValue of Row` gets the groups.
 *
 * @param BoundedRows<string, Row> $rows
 */
function bounded_templates_are_not_checked(BoundedRows $rows): void
{
    $_grouped = $rows->groupBy(['type', 'type']);
    assertType('BoundedRows<array-key, BoundedRows<array-key, BoundedRows<int, Row>>>', $_grouped);
}
?>
