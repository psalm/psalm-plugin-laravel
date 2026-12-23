<?php declare(strict_types=1);

use App\Models\CollectionGroupingModel;
use Illuminate\Support\Collection;

/**
 * @template V
 * @template M
 * @extends Collection<int, V>
 */
final class Issue2005WithMeta extends Collection {}

/**
 * Known limitation (see the keepsBaseTemplateLayout() docblock in CollectionGroupByKeyByHandler): for a subclass
 * whose own template list is not `<TKey, TValue>`, the handler declines and Psalm projects the stub's
 * `static<array-key, TValue>` return through `@extends`. No parent template binds M, so the class loses all its type
 * arguments: not wrong, but less precise than `Issue2005WithMeta<CollectionGroupingModel, string>`.
 * Rewriting the slots ourselves is not possible without mapping the subclass's templates back to the base's
 * TKey/TValue, and declining is the conservative choice (#1917).
 */
/** @param Issue2005WithMeta<CollectionGroupingModel, string> $c */
function different_template_list_is_not_rewritten(Issue2005WithMeta $c): void
{
    $_keyed = $c->keyBy('foreign_id');
                                                               \Psalm\Testing\assertType('Issue2005WithMeta', $_keyed);
}
?>
