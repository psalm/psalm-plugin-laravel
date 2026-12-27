--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\GroupByTemplateLessCollection;

use App\Collections\CollectionGroupingCollection;
use App\Models\CollectionGroupingModel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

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
        /** @psalm-check-type-exact $_single = Collection<array-key, OpenRules&static> */

        $_nested = $this->groupBy(['type', 'n']);
        /** @psalm-check-type-exact $_nested = Collection<array-key, Collection<array-key, OpenRules&static>> */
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
    /** @psalm-check-type-exact $_grouped = Collection<array-key, RuleCollection> */

    foreach ($rules->groupBy('type') as $group) {
        /** @psalm-check-type-exact $group = RuleCollection */
        $group->active();
    }

    $_first = $rules->groupBy('type')->first();
    /** @psalm-check-type-exact $_first = RuleCollection|null */

    $_counts = $rules->groupBy('type')->map(static fn (RuleCollection $group): int => $group->count());
    /** @psalm-check-type-exact $_counts = Collection<array-key, int<0, max>> */

    $_chained = $rules->groupBy('type')->filter()->first()?->active();
    /** @psalm-check-type-exact $_chained = RuleCollection|null */

    $_generic = (new FixedGenericRules())->groupBy('type');
    /** @psalm-check-type-exact $_generic = Collection<array-key, FixedGenericRules> */
}

function callback_selector_keys(RuleCollection $rules, string $field): void
{
    // Keys follow groupBy('column'): an int, a bool or an int-backed enum is an int key; PHP casts a numeric
    // string key to int, so any string (and a Stringable or string-backed enum) is an array key.
    $_string = $rules->groupBy(static fn (Rule $rule): string => $rule->type);
    /** @psalm-check-type-exact $_string = Collection<array-key, RuleCollection> */

    $_literal = $rules->groupBy(static fn (Rule $rule): string => $rule->n > 0 ? 'on' : 'off');
    /** @psalm-check-type-exact $_literal = Collection<array-key, RuleCollection> */

    $_int = $rules->groupBy(static fn (Rule $rule): int => $rule->n);
    /** @psalm-check-type-exact $_int = Collection<int, RuleCollection> */

    $_enum = $rules->groupBy(static fn (Rule $rule): Suit => $rule->n > 0 ? Suit::Hearts : Suit::Hearts);
    /** @psalm-check-type-exact $_enum = Collection<array-key, RuleCollection> */

    $_stringable = $rules->groupBy(static fn (Rule $rule): Label => $rule->n > 0 ? new Label() : new Label());
    /** @psalm-check-type-exact $_stringable = Collection<array-key, RuleCollection> */

    $_untyped = $rules->groupBy(static fn ($rule) => $rule->n);
    /** @psalm-check-type-exact $_untyped = Collection<int, RuleCollection> */

    $_field = $rules->groupBy($field);
    /** @psalm-check-type-exact $_field = Collection<array-key, RuleCollection> */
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
        /** @psalm-check-type-exact $_callable = RuleCollection|Collection<array-key, Collection<array-key, mixed>> */
    }

    private static function select(Rule $rule, int $_key): int
    {
        return $rule->n;
    }
}

/**
 * Type arguments on a class without templates are ignored (TooManyTemplateParams): it is still grouped as one.
 *
 * @param RuleCollection<int, Rule> $rules
 */
function over_annotated_receiver(RuleCollection $rules): void
{
    $_grouped = $rules->groupBy('type');
    /** @psalm-check-type-exact $_grouped = Collection<array-key, RuleCollection> */
}

function preserve_keys(RuleCollection $rules, StringKeyedRules $keyed, bool $flag): void
{
    $_true = $rules->groupBy('type', true);
    /** @psalm-check-type-exact $_true = Collection<array-key, RuleCollection> */

    $_dynamic = $rules->groupBy('type', $flag);
    /** @psalm-check-type-exact $_dynamic = Collection<array-key, RuleCollection> */

    $_named = $rules->groupBy(preserveKeys: true, groupBy: 'type');
    /** @psalm-check-type-exact $_named = Collection<array-key, RuleCollection> */

    // Renumbered groups do not fit the subclass's fixed string keys: they are typed as the generic base class.
    $_renumbered = $keyed->groupBy('type');
    /** @psalm-check-type-exact $_renumbered = Collection<array-key, Collection<int, Rule>> */

    $_false = $keyed->groupBy('type', false);
    /** @psalm-check-type-exact $_false = Collection<array-key, Collection<int, Rule>> */

    $_kept = $keyed->groupBy('type', true);
    /** @psalm-check-type-exact $_kept = Collection<array-key, StringKeyedRules> */

    $_maybe = $keyed->groupBy('type', $flag);
    /** @psalm-check-type-exact $_maybe = Collection<array-key, Collection<int|string, Rule>> */
}

function eloquent_subclass(CollectionGroupingCollection $items, StringKeyedModels $keyed): void
{
    $_renumbered = $keyed->groupBy('foreign_id');
    /** @psalm-check-type-exact $_renumbered = Collection<int, EloquentCollection<int, CollectionGroupingModel>> */

    $_kept = $keyed->groupBy('foreign_id', true);
    /** @psalm-check-type-exact $_kept = Collection<int, StringKeyedModels> */

    $_column = $items->groupBy('foreign_id');
    /** @psalm-check-type-exact $_column = Collection<int, CollectionGroupingCollection> */

    $items->groupBy('foreign_id')->each(static function ($_group): void {
        /** @psalm-check-type-exact $_group = CollectionGroupingCollection */
    });

    $_callback = $items->groupBy(static fn (CollectionGroupingModel $model): int => $model->foreign_id);
    /** @psalm-check-type-exact $_callback = Collection<int, CollectionGroupingCollection> */
}

function nested_selectors(RuleCollection $rules, CollectionGroupingCollection $items): void
{
    $_support = $rules->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_support = Collection<array-key, Collection<array-key, RuleCollection>> */

    $_eloquent = $items->groupBy(['label', 'nullable_id']);
    /** @psalm-check-type-exact $_eloquent = Collection<array-key, Collection<array-key, CollectionGroupingCollection>> */

    $_three = $items->groupBy(['foreign_id', 'label', 'active']);
    /** @psalm-check-type-exact $_three = Collection<int, Collection<array-key, Collection<int, CollectionGroupingCollection>>> */
}
?>
--EXPECTF--
TooManyTemplateParams on line %d: App\Sandbox\GroupByTemplateLessCollection\RuleCollection<int, App\Sandbox\GroupByTemplateLessCollection\Rule> has too many template params, expecting 0
