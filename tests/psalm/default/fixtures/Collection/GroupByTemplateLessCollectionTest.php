<?php declare(strict_types=1);

namespace App\Sandbox\GroupByTemplateLessCollection;

use App\Collections\CollectionGroupingCollection;
use App\Models\CollectionGroupingModel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

final class Rule
{
    public string $type = '';
    public int $n = 0;
}

final class Label implements \Stringable
{
    public function __toString(): string
    {
        return '';
    }
}

enum Suit: string
{
    case Hearts = 'h';
}

/** @extends Collection<int, Rule> */
final class RuleCollection extends Collection
{
    public function active(): self
    {
        return $this;
    }
}

/** @extends Collection<string, Rule> */
final class StringKeyedRules extends Collection {}

/** @extends EloquentCollection<string, CollectionGroupingModel> */
final class StringKeyedModels extends EloquentCollection {}

/** @extends Collection<int, Rule> */
class OpenRules extends Collection
{
    public function grouped(): void
    {
        // `$this` may be a subclass: the groups keep the late static binding.
        $_single = $this->groupBy('type');
        assertType('Collection<array-key, OpenRules&static>', $_single);

        $_nested = $this->groupBy(['type', 'n']);
        assertType('Collection<array-key, Collection<array-key, OpenRules&static>>', $_nested);
    }
}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends Collection<TKey, TValue>
 */
class GenericRules extends Collection {}

/** @extends GenericRules<int, Rule> */
final class FixedGenericRules extends GenericRules {}

/**
 * Laravel builds the result and every group with newInstance() (`new static` before 13.x): the groups are the
 * subclass, the result is typed as the generic base class because the subclass cannot carry the nesting.
 */
function string_selector(RuleCollection $rules): void
{
    $_grouped = $rules->groupBy('type');
    assertType('Collection<array-key, RuleCollection>', $_grouped);

    foreach ($rules->groupBy('type') as $group) {
        assertType('RuleCollection', $group);
        $group->active();
    }

    $_first = $rules->groupBy('type')->first();
    assertType('RuleCollection|null', $_first);

    $_counts = $rules->groupBy('type')->map(static fn (RuleCollection $group): int => $group->count());
    assertType('Collection<array-key, int<0, max>>', $_counts);

    $_chained = $rules->groupBy('type')->filter()->first()?->active();
    assertType('RuleCollection|null', $_chained);

    $_generic = (new FixedGenericRules())->groupBy('type');
    assertType('Collection<array-key, FixedGenericRules>', $_generic);
}

function callback_selector_keys(RuleCollection $rules, string $field): void
{
    // Keys follow groupBy('column'): an int, a bool or an int-backed enum is an int key; PHP casts a numeric
    // string key to int, so any string (and a Stringable or string-backed enum) is an array key.
    $_string = $rules->groupBy(static fn (Rule $rule): string => $rule->type);
    assertType('Collection<array-key, RuleCollection>', $_string);

    $_literal = $rules->groupBy(static fn (Rule $rule): string => $rule->n > 0 ? 'on' : 'off');
    assertType('Collection<array-key, RuleCollection>', $_literal);

    $_int = $rules->groupBy(static fn (Rule $rule): int => $rule->n);
    assertType('Collection<int, RuleCollection>', $_int);

    $_enum = $rules->groupBy(static fn (Rule $rule): Suit => $rule->n > 0 ? Suit::Hearts : Suit::Hearts);
    assertType('Collection<array-key, RuleCollection>', $_enum);

    $_stringable = $rules->groupBy(static fn (Rule $rule): Label => $rule->n > 0 ? new Label() : new Label());
    assertType('Collection<array-key, RuleCollection>', $_stringable);

    $_untyped = $rules->groupBy(static fn ($rule) => $rule->n);
    assertType('Collection<int, RuleCollection>', $_untyped);

    $_field = $rules->groupBy($field);
    assertType('Collection<array-key, RuleCollection>', $_field);
}

final class PrivateSelector
{
    public static function grouped(RuleCollection $rules): void
    {
        self::groupByCallable($rules, [self::class, 'select']);
    }

    /**
     * A `callable` may be an array callable private to the caller (`select()`): `useAsCallable()` checks it from the
     * collection's scope and groups by its two elements, so the handler declines and the stub answers.
     *
     * @param callable(Rule, int): int $callable
     */
    private static function groupByCallable(RuleCollection $rules, callable $callable): void
    {
        $_callable = $rules->groupBy($callable);
        assertType('RuleCollection|Collection<array-key, Collection<array-key, mixed>>', $_callable);
    }

    private static function select(Rule $rule, int $_key): int
    {
        return $rule->n;
    }
}

// Type arguments on a class without templates are ignored (TooManyTemplateParams): it is still grouped as one.
// Psalm reports the docblock's line, which has to hold the marker.
/** @param RuleCollection<int, Rule> $rules */ function over_annotated_receiver(RuleCollection $rules): void // error: TooManyTemplateParams "App\Sandbox\GroupByTemplateLessCollection\RuleCollection<int, App\Sandbox\GroupByTemplateLessCollection\Rule> has too many template params, expecting 0"
{
    $_grouped = $rules->groupBy('type');
    assertType('Collection<array-key, RuleCollection>', $_grouped);
}

function preserve_keys(RuleCollection $rules, StringKeyedRules $keyed, bool $flag): void
{
    $_true = $rules->groupBy('type', true);
    assertType('Collection<array-key, RuleCollection>', $_true);

    $_dynamic = $rules->groupBy('type', $flag);
    assertType('Collection<array-key, RuleCollection>', $_dynamic);

    $_named = $rules->groupBy(preserveKeys: true, groupBy: 'type');
    assertType('Collection<array-key, RuleCollection>', $_named);

    // Renumbered groups do not fit the subclass's fixed string keys: they are typed as the generic base class.
    $_renumbered = $keyed->groupBy('type');
    assertType('Collection<array-key, Collection<int, Rule>>', $_renumbered);

    $_false = $keyed->groupBy('type', false);
    assertType('Collection<array-key, Collection<int, Rule>>', $_false);

    $_kept = $keyed->groupBy('type', true);
    assertType('Collection<array-key, StringKeyedRules>', $_kept);

    $_maybe = $keyed->groupBy('type', $flag);
    assertType('Collection<array-key, Collection<int|string, Rule>>', $_maybe);
}

function eloquent_subclass(CollectionGroupingCollection $items, StringKeyedModels $keyed): void
{
    $_renumbered = $keyed->groupBy('foreign_id');
    assertType('EloquentCollection<int, EloquentCollection<int, CollectionGroupingModel>>', $_renumbered);

    $_kept = $keyed->groupBy('foreign_id', true);
    assertType('EloquentCollection<int, StringKeyedModels>', $_kept);

    $_column = $items->groupBy('foreign_id');
    assertType('EloquentCollection<int, CollectionGroupingCollection>', $_column);

    $_callback = $items->groupBy(static fn (CollectionGroupingModel $model): int => $model->foreign_id);
    assertType('EloquentCollection<int, CollectionGroupingCollection>', $_callback);
}

function nested_selectors(RuleCollection $rules, CollectionGroupingCollection $items): void
{
    $_support = $rules->groupBy(['type', 'n']);
    assertType('Collection<array-key, Collection<array-key, RuleCollection>>', $_support);

    $_eloquent = $items->groupBy(['label', 'nullable_id']);
    assertType('Collection<array-key, EloquentCollection<array-key, CollectionGroupingCollection>>', $_eloquent);

    $_three = $items->groupBy(['foreign_id', 'label', 'active']);
    assertType('Collection<int, Collection<array-key, EloquentCollection<int, CollectionGroupingCollection>>>', $_three);
}
?>
