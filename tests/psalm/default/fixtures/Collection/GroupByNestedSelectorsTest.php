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
                                                                                                                         \Psalm\Testing\assertType('Rows<array-key, Rows<array-key, Rows<int, Rule>&static>&static>&static', $_static);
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
                                                                                                              

    $_kept = $rules->groupBy(['type', 'n'], true); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, Collection<int, Rule>>>', $_two);
                                                                                                                  

    $_named = $rules->groupBy(preserveKeys: true, groupBy: ['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, Collection<string, Rule>>>', $_kept);
                                                                                                                   

    $_dynamic = $rules->groupBy(['type', 'n'], $flag); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, Collection<string, Rule>>>', $_named);
                                                                                                                         

    $_three = $rules->groupBy(['type', 'n', 'type']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, Collection<int|string, Rule>>>', $_dynamic);
                                                                                                                                       

    $_single = $rules->groupBy(['type']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, Collection<array-key, Collection<int, Rule>>>>', $_three);
                                                                                          

    $_closures = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'type', static fn (Rule $rule): string => $rule->type]); \Psalm\Testing\assertType('Collection<array-key, Collection<int, Rule>>', $_single);
                                                                                                                                    

    // `Closure` has no method `type`, so the pair is two selectors.
    $_closurePair = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'type']); \Psalm\Testing\assertType('Collection<int, Collection<array-key, Collection<array-key, Collection<int, Rule>>>>', $_closures);
                                                                                                                

    // A `callable` may be a string, which useAsCallable() reads as a path: its return type proves no key.
    $_callable = $rules->groupBy(['type', $callable]); \Psalm\Testing\assertType('Collection<int, Collection<array-key, Collection<int, Rule>>>', $_closurePair);
                                                                                                                    \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, Collection<int, Rule>>>', $_callable);
}

/** @param EloquentCollection<int, CollectionGroupingModel> $models */
function eloquent_receiver(EloquentCollection $models): void
{
    // Eloquent's map() turns a collection of non-models into toBase(): only the two innermost levels stay Eloquent.
    $_two = $models->groupBy(['label', 'nullable_id']);
                                                                                                                                                 

    $_three = $models->groupBy(['label', 'nullable_id', 'label']); \Psalm\Testing\assertType('Collection<array-key, EloquentCollection<array-key, EloquentCollection<int, CollectionGroupingModel>>>', $_two);
                                                                                                                                                                          

    // Each selector keys its level like groupBy('column') does.
    $_columns = $models->groupBy(['foreign_id', 'active']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, EloquentCollection<array-key, EloquentCollection<int, CollectionGroupingModel>>>>', $_three);
                                                                                                                                         

    $_single = $models->groupBy(['foreign_id']); \Psalm\Testing\assertType('Collection<int, EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>>>', $_columns);
                                                                                                                        \Psalm\Testing\assertType('EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>>', $_single);
}

/**
 * @param Rows<string, Rule> $rows
 * @param ModelRows<int, CollectionGroupingModel> $modelRows
 */
function generic_subclasses(Rows $rows, ModelRows $modelRows): void
{
    $_rows = $rows->groupBy(['type', 'n']);
                                                                                             

    $_modelRows = $modelRows->groupBy(['label', 'nullable_id', 'label']); \Psalm\Testing\assertType('Rows<array-key, Rows<array-key, Rows<int, Rule>>>', $_rows);
                                                                                                                                                             \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, ModelRows<array-key, ModelRows<int, CollectionGroupingModel>>>>', $_modelRows);
}
?>
