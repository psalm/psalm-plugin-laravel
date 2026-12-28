<?php declare(strict_types=1);

namespace App\Sandbox\GroupByNestedSelectors;

use App\Models\CollectionGroupingModel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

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
        assertType('Rows<array-key, Rows<array-key, Rows<int, Rule>&static>&static>&static', $_static);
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

    $_kept = $rules->groupBy(['type', 'n'], true);
    assertType('Collection<array-key, Collection<array-key, Collection<int, Rule>>>', $_two);

    $_named = $rules->groupBy(preserveKeys: true, groupBy: ['type', 'n']);
    assertType('Collection<array-key, Collection<array-key, Collection<string, Rule>>>', $_kept);

    $_dynamic = $rules->groupBy(['type', 'n'], $flag);
    assertType('Collection<array-key, Collection<array-key, Collection<string, Rule>>>', $_named);

    $_three = $rules->groupBy(['type', 'n', 'type']);
    assertType('Collection<array-key, Collection<array-key, Collection<int|string, Rule>>>', $_dynamic);

    $_single = $rules->groupBy(['type']);
    assertType('Collection<array-key, Collection<array-key, Collection<array-key, Collection<int, Rule>>>>', $_three);

    $_closures = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'type', static fn (Rule $rule): string => $rule->type]);
    assertType('Collection<array-key, Collection<int, Rule>>', $_single);

    // `Closure` has no method `type`, so the pair is two selectors.
    $_closurePair = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'type']);
    assertType('Collection<int, Collection<array-key, Collection<array-key, Collection<int, Rule>>>>', $_closures);

    // A `callable` may be a string, which useAsCallable() reads as a path: its return type proves no key.
    $_callable = $rules->groupBy(['type', $callable]);
    assertType('Collection<int, Collection<array-key, Collection<int, Rule>>>', $_closurePair);
    assertType('Collection<array-key, Collection<array-key, Collection<int, Rule>>>', $_callable);
}

/** @param EloquentCollection<int, CollectionGroupingModel> $models */
function eloquent_receiver(EloquentCollection $models): void
{
    // Eloquent's map() turns a collection of non-models into toBase(): only the two innermost levels stay Eloquent.
    $_two = $models->groupBy(['label', 'nullable_id']);

    $_three = $models->groupBy(['label', 'nullable_id', 'label']);
    assertType('Collection<array-key, EloquentCollection<array-key, EloquentCollection<int, CollectionGroupingModel>>>', $_two);

    // Each selector keys its level like groupBy('column') does.
    $_columns = $models->groupBy(['foreign_id', 'active']);
    assertType('Collection<array-key, Collection<array-key, EloquentCollection<array-key, EloquentCollection<int, CollectionGroupingModel>>>>', $_three);

    $_single = $models->groupBy(['foreign_id']);
    assertType('Collection<int, EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>>>', $_columns);
    assertType('EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>>', $_single);
}

/**
 * @param Rows<string, Rule> $rows
 * @param ModelRows<int, CollectionGroupingModel> $modelRows
 */
function generic_subclasses(Rows $rows, ModelRows $modelRows): void
{
    $_rows = $rows->groupBy(['type', 'n']);

    $_modelRows = $modelRows->groupBy(['label', 'nullable_id', 'label']);
    assertType('Rows<array-key, Rows<array-key, Rows<int, Rule>>>', $_rows);
    assertType('Collection<array-key, Collection<array-key, ModelRows<array-key, ModelRows<int, CollectionGroupingModel>>>>', $_modelRows);
}
?>
