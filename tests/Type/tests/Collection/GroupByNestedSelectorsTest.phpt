--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\GroupByNestedSelectors;

use App\Models\CollectionGroupingModel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

final class Rule
{
    public string $type = '';
    public int $n = 0;
}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends Collection<TKey, TValue>
 */
class Rows extends Collection
{
    /** @param static<string, Rule> $rows */
    public function grouped(self $rows): void
    {
        // A late-static receiver may be a subclass: every level built by newInstance() keeps the binding.
        $_static = $rows->groupBy(['type', 'n']);
        /** @psalm-check-type-exact $_static = Rows<array-key, Rows<array-key, Rows<int, Rule>&static>&static>&static */
    }
}

/**
 * @template TKey of array-key
 * @template TModel of \Illuminate\Database\Eloquent\Model
 * @extends EloquentCollection<TKey, TModel>
 */
class ModelRows extends EloquentCollection {}

/**
 * `groupBy([$a, $b, ...])` nests one level per selector (`$result->map->groupBy($rest)`).
 *
 * @param Collection<string, Rule> $rules
 * @param callable(Rule, int): int $callable
 */
function support_receiver(Collection $rules, bool $flag, callable $callable): void
{
    $_two = $rules->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_two = Collection<array-key, Collection<array-key, Collection<int, Rule>>> */

    $_kept = $rules->groupBy(['type', 'n'], true);
    /** @psalm-check-type-exact $_kept = Collection<array-key, Collection<array-key, Collection<string, Rule>>> */

    $_named = $rules->groupBy(preserveKeys: true, groupBy: ['type', 'n']);
    /** @psalm-check-type-exact $_named = Collection<array-key, Collection<array-key, Collection<string, Rule>>> */

    $_dynamic = $rules->groupBy(['type', 'n'], $flag);
    /** @psalm-check-type-exact $_dynamic = Collection<array-key, Collection<array-key, Collection<int|string, Rule>>> */

    $_three = $rules->groupBy(['type', 'n', 'type']);
    /** @psalm-check-type-exact $_three = Collection<array-key, Collection<array-key, Collection<array-key, Collection<int, Rule>>>> */

    $_single = $rules->groupBy(['type']);
    /** @psalm-check-type-exact $_single = Collection<array-key, Collection<int, Rule>> */

    $_closures = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'type', static fn (Rule $rule): string => $rule->type]);
    /** @psalm-check-type-exact $_closures = Collection<int, Collection<array-key, Collection<array-key, Collection<int, Rule>>>> */

    // `Closure` has no method `type`, so the pair is two selectors.
    $_closurePair = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'type']);
    /** @psalm-check-type-exact $_closurePair = Collection<int, Collection<array-key, Collection<int, Rule>>> */

    // A `callable` may be a string, which useAsCallable() reads as a path: its return type proves no key.
    $_callable = $rules->groupBy(['type', $callable]);
    /** @psalm-check-type-exact $_callable = Collection<array-key, Collection<array-key, Collection<int, Rule>>> */
}

/** @param EloquentCollection<int, CollectionGroupingModel> $models */
function eloquent_receiver(EloquentCollection $models): void
{
    // Eloquent's map() turns a collection of non-models into toBase(): only the two innermost levels stay Eloquent.
    $_two = $models->groupBy(['label', 'nullable_id']);
    /** @psalm-check-type-exact $_two = Collection<array-key, EloquentCollection<array-key, EloquentCollection<int, CollectionGroupingModel>>> */

    $_three = $models->groupBy(['label', 'nullable_id', 'label']);
    /** @psalm-check-type-exact $_three = Collection<array-key, Collection<array-key, EloquentCollection<array-key, EloquentCollection<int, CollectionGroupingModel>>>> */

    // Each selector keys its level like groupBy('column') does.
    $_columns = $models->groupBy(['foreign_id', 'active']);
    /** @psalm-check-type-exact $_columns = Collection<int, EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>>> */

    $_single = $models->groupBy(['foreign_id']);
    /** @psalm-check-type-exact $_single = EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>> */
}

/**
 * @param Rows<string, Rule> $rows
 * @param ModelRows<int, CollectionGroupingModel> $modelRows
 */
function generic_subclasses(Rows $rows, ModelRows $modelRows): void
{
    $_rows = $rows->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_rows = Rows<array-key, Rows<array-key, Rows<int, Rule>>> */

    $_modelRows = $modelRows->groupBy(['label', 'nullable_id', 'label']);
    /** @psalm-check-type-exact $_modelRows = Collection<array-key, Collection<array-key, ModelRows<array-key, ModelRows<int, CollectionGroupingModel>>>> */
}
?>
--EXPECTF--
