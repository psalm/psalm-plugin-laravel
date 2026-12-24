--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\GroupByNestedSelectorsKnownLimitation;

use App\Collections\CollectionGroupingCollection;
use Illuminate\Support\Collection;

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
 * Known limitations of CollectionGroupByKeyByHandler, see docs/contributing/decisions.md, "`groupBy()` on
 * template-less collections and selector lists".
 *
 * The levels are rebuilt as the receiver class without checking its template bounds, like the stub's `static<...>`:
 * `TKey of string` gets `array-key` and `int` keys, `TValue of Row` gets the groups.
 *
 * @param BoundedRows<string, Row> $rows
 */
function bounded_templates_are_not_checked(BoundedRows $rows): void
{
    $_grouped = $rows->groupBy(['type', 'type']);
    /** @psalm-check-type-exact $_grouped = BoundedRows<array-key, BoundedRows<array-key, BoundedRows<int, Row>>> */
}

/**
 * The outer `Eloquent\Collection<int, CollectionGroupingCollection>` breaks the `TModel of Model` bound, reported on
 * a chained closure method as for a base Eloquent receiver (#1229).
 */
function template_less_eloquent_result_breaks_the_model_bound(CollectionGroupingCollection $items): void
{
    $items->groupBy('foreign_id')->each(static function ($_group): void {
        /** @psalm-check-type-exact $_group = CollectionGroupingCollection */
    });
}
?>
--EXPECTF--
InvalidTemplateParam on line %d: Extended template param TModel of Illuminate\Database\Eloquent\Collection<int, App\Collections\CollectionGroupingCollection>&static expects type Illuminate\Database\Eloquent\Model, type App\Collections\CollectionGroupingCollection given
