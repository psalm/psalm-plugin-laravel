--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\GroupByNestedSelectorsDecline;

use App\Models\CollectionGroupingModel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\EnumeratesValues;

final class Rule
{
    public string $type = '';
    public int $n = 0;
}

final class Selector
{
    public static function key(Rule $rule): string
    {
        return $rule->type;
    }

    public function method(Rule $rule): string
    {
        return $rule->type;
    }
}

/** @extends Collection<int, Rule> */
final class RuleCollection extends Collection {}

/** @extends Collection<int, Rule> */
final class OwnGroupBy extends Collection
{
    #[\Override]
    public function groupBy($groupBy, $preserveKeys = false)
    {
        return parent::groupBy($groupBy, $preserveKeys);
    }
}

trait GroupsItself
{
    /**
     * @param mixed $groupBy
     * @param bool $preserveKeys
     * @return static
     */
    public function groupBy($groupBy, $preserveKeys = false)
    {
        return $this;
    }
}

/** @extends Collection<int, Rule> */
final class TraitGroupBy extends Collection
{
    use GroupsItself;
}

/** @extends Collection<int, Rule> */
final class OwnNewInstance extends Collection
{
    /**
     * Not `#[\Override]`: Laravel 12.x has no newInstance().
     *
     * @param \Illuminate\Contracts\Support\Arrayable<int, Rule>|iterable<int, Rule>|null $items
     * @return static
     */
    protected function newInstance($items = [])
    {
        return new static($items);
    }
}

/** @extends Collection<int, Rule> */
final class OwnMap extends Collection
{
    #[\Override]
    public function map(callable $callback)
    {
        return parent::map($callback);
    }
}

/** @extends EloquentCollection<int, CollectionGroupingModel> */
final class OwnToBase extends EloquentCollection
{
    #[\Override]
    public function toBase()
    {
        return parent::toBase();
    }
}

/** @extends EloquentCollection<int, CollectionGroupingModel> */
final class OwnContains extends EloquentCollection
{
    #[\Override]
    public function contains($key, $operator = null, $value = null)
    {
        return parent::contains($key, $operator, $value);
    }
}

/** @extends EloquentCollection<int, CollectionGroupingModel> */
final class OwnAll extends EloquentCollection
{
    #[\Override]
    public function all()
    {
        return parent::all();
    }
}

/** @extends Collection<int, Rule> */
final class AliasedMap extends Collection
{
    /** @use EnumeratesValues<int, Rule> */
    use EnumeratesValues {
        each as map;
    }
}

/** @extends Collection<int, Rule> */
final class MapProperty extends Collection
{
    public mixed $map = null;
}

/** @extends Collection<int, Rule> */
final class OwnUseAsCallable extends Collection
{
    #[\Override]
    protected function useAsCallable($value)
    {
        return parent::useAsCallable($value);
    }
}

/** @extends Collection<int, Rule> */
final class OwnMagicGet extends Collection
{
    /** @param string $key */
    #[\Override]
    public function __get($key)
    {
        return parent::__get($key);
    }
}

/** @mixin Collection<int, Rule> */
final class MixinOwner
{
    /** @param list<mixed> $args */
    public function __call(string $name, array $args): mixed
    {
        return null;
    }
}

/** @extends Collection<int, Rule> */
final class OwnValueRetriever extends Collection
{
    #[\Override]
    protected function valueRetriever($value)
    {
        return parent::valueRetriever($value);
    }
}

/**
 * @template V
 * @template K of array-key
 * @extends Collection<K, V>
 */
final class Reversed extends Collection
{
    /** @psalm-if-this-is Collection<string, Rule> */
    public function narrowedThis(): void
    {
        // The dispatched class is Reversed, the receiver a base collection: the levels are not rebuilt as Reversed.
        $_narrowed = $this->groupBy(['type', 'n']);
        /** @psalm-check-type-exact $_narrowed = Collection<array-key, Collection<array-key, mixed>> */
    }
}

/**
 * Laravel calls a two-element list as one callback when it is callable, and `array_shift()` hands it the last two
 * selectors of a longer list: the stub's Support fallback answers.
 *
 * @param Collection<int, Rule> $rules
 * @param callable(Rule, int): int $callable
 */
function callable_lists(Collection $rules, RuleCollection $custom, Selector $selector, callable $callable): void
{
    $_static = $rules->groupBy([Selector::class, 'key']);
    /** @psalm-check-type-exact $_static = Collection<array-key, Collection<array-key, mixed>> */

    $_object = $rules->groupBy([$selector, 'method']);
    /** @psalm-check-type-exact $_object = Collection<array-key, Collection<array-key, mixed>> */

    $_suffix = $rules->groupBy(['n', Selector::class, 'key']);
    /** @psalm-check-type-exact $_suffix = Collection<array-key, Collection<array-key, mixed>> */

    $_closureMethod = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'call']);
    /** @psalm-check-type-exact $_closureMethod = Collection<array-key, Collection<array-key, mixed>> */

    $_lateStatic = $rules->groupBy(['n', 'static', 'map']);
    /** @psalm-check-type-exact $_lateStatic = Collection<array-key, Collection<array-key, mixed>> */

    // `str` is the `Str` facade alias, so `['str', 'lower']` is a callable.
    $_alias = $rules->groupBy(['type', 'str', 'lower']);
    /** @psalm-check-type-exact $_alias = Collection<array-key, Collection<array-key, mixed>> */

    // A `callable` value may be a string naming a method of `Closure`.
    $_closureCallable = $rules->groupBy([static fn (Rule $rule): int => $rule->n, $callable]);
    /** @psalm-check-type-exact $_closureCallable = Collection<array-key, Collection<array-key, mixed>> */

    $_customSuffix = $custom->groupBy(['n', Selector::class, 'key']);
    /** @psalm-check-type-exact $_customSuffix = Collection<array-key, Collection<array-key, mixed>> */
}

/**
 * @param Collection<int, Rule> $rules
 * @param list<string> $list
 * @param array<string, string> $map
 * @param list{0: string, 1?: string} $optional
 * @param list{string} $args
 */
function unknown_lists(Collection $rules, RuleCollection $custom, array $list, array $map, array $optional, string $dynamic, array $args): void
{
    $_list = $rules->groupBy($list);
    /** @psalm-check-type-exact $_list = Collection<array-key, Collection<array-key, mixed>> */

    $_customList = $custom->groupBy($list);
    /** @psalm-check-type-exact $_customList = Collection<array-key, Collection<array-key, mixed>> */

    $_map = $rules->groupBy($map);
    /** @psalm-check-type-exact $_map = Collection<array-key, Collection<array-key, mixed>> */

    $_keyed = $rules->groupBy(['a' => 'type', 'b' => 'n']);
    /** @psalm-check-type-exact $_keyed = Collection<array-key, Collection<array-key, mixed>> */

    $_optional = $rules->groupBy($optional);
    /** @psalm-check-type-exact $_optional = Collection<array-key, Collection<array-key, mixed>> */

    $_dynamicFirst = $rules->groupBy([$dynamic, 'type']);
    /** @psalm-check-type-exact $_dynamicFirst = Collection<array-key, Collection<array-key, mixed>> */

    $_empty = $rules->groupBy([]);
    /** @psalm-check-type-exact $_empty = Collection<array-key, Collection<array-key, mixed>> */

    $_customEmpty = $custom->groupBy([]);
    /** @psalm-check-type-exact $_customEmpty = Collection<array-key, Collection<array-key, mixed>> */

    $_unpacked = $custom->groupBy(...$args);
    /** @psalm-check-type-exact $_unpacked = RuleCollection */
}

function overrides(
    OwnGroupBy $own,
    TraitGroupBy $trait,
    OwnNewInstance $newInstance,
    OwnMap $map,
    OwnToBase $toBase,
    OwnContains $contains,
    OwnAll $all,
    OwnMagicGet $magicGet,
    AliasedMap $aliasedMap,
    MapProperty $mapProperty,
    OwnUseAsCallable $useAsCallable,
    OwnValueRetriever $retriever,
): void {
    $_own = $own->groupBy('type');
    /** @psalm-check-type-exact $_own = OwnGroupBy */

    $_trait = $trait->groupBy('type');
    /** @psalm-check-type-exact $_trait = TraitGroupBy */

    $_newInstance = $newInstance->groupBy('type');
    /** @psalm-check-type-exact $_newInstance = OwnNewInstance */

    // A single level never runs through map(): only the nested form declines.
    $_mapSingle = $map->groupBy('type');
    /** @psalm-check-type-exact $_mapSingle = Collection<array-key, OwnMap> */

    $_mapNested = $map->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_mapNested = Collection<array-key, Collection<array-key, mixed>> */

    // Eloquent's nested map() decides `toBase()` through contains(), and `toBase()` reads all().
    $_toBaseSingle = $toBase->groupBy('foreign_id');
    /** @psalm-check-type-exact $_toBaseSingle = EloquentCollection<int, OwnToBase> */

    $_toBaseNested = $toBase->groupBy(['foreign_id', 'active']);
    /** @psalm-check-type-exact $_toBaseNested = Collection<array-key, Collection<array-key, mixed>> */

    $_containsNested = $contains->groupBy(['foreign_id', 'active']);
    /** @psalm-check-type-exact $_containsNested = Collection<array-key, Collection<array-key, mixed>> */

    $_allNested = $all->groupBy(['foreign_id', 'active']);
    /** @psalm-check-type-exact $_allNested = Collection<array-key, Collection<array-key, mixed>> */

    // `$result->map->groupBy()` runs `__get()` and `map()`: an override, a `map` property or an alias of `map` changes it.
    $_magicGetNested = $magicGet->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_magicGetNested = Collection<array-key, Collection<array-key, mixed>> */

    $_aliasedMap = $aliasedMap->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_aliasedMap = Collection<array-key, Collection<array-key, mixed>> */

    $_mapProperty = $mapProperty->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_mapProperty = Collection<array-key, Collection<array-key, mixed>> */

    $_mapPropertySingle = $mapProperty->groupBy('type');
    /** @psalm-check-type-exact $_mapPropertySingle = Collection<array-key, MapProperty> */

    $_useAsCallable = $useAsCallable->groupBy('type');
    /** @psalm-check-type-exact $_useAsCallable = OwnUseAsCallable */

    $_retriever = $retriever->groupBy('type');
    /** @psalm-check-type-exact $_retriever = OwnValueRetriever */
}

/**
 * @template C of Collection<int, Rule>
 * @param C $bound
 * @param Reversed<Rule, string> $reversed
 * @param Collection<int, Rule>&Reversed<Rule, int> $intersection
 * @param Collection<int, Rule>|Reversed<Rule, int> $mixedUnion
 * @param Collection<string, Rule>|RuleCollection $customUnion
 */
function receivers(Collection $bound, Reversed $reversed, $intersection, $mixedUnion, $customUnion, MixinOwner $mixin): void
{
    // The provider runs for the mixin class, but `__call()` decides what comes back.
    $_mixin = $mixin->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_mixin = Collection<array-key, Collection<array-key, mixed>> */

    $_bound = $bound->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_bound = Collection<array-key, Collection<array-key, mixed>> */

    $_reversed = $reversed->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_reversed = Collection<array-key, Collection<array-key, mixed>> */

    $_intersection = $intersection->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_intersection = Collection<array-key, Collection<array-key, mixed>> */

    $_mixedUnion = $mixedUnion->groupBy(['type', 'n']);
    /** @psalm-check-type-exact $_mixedUnion = Collection<array-key, Collection<array-key, mixed>> */

    // Each branch is answered for itself.
    $_customUnion = $customUnion->groupBy('type');
    /** @psalm-check-type-exact $_customUnion = Collection<array-key, Collection<int, Rule>&static>|Collection<array-key, RuleCollection> */
}
?>
--EXPECTF--
InvalidReturnType on line %d: The declared return type %s for App\Sandbox\GroupByNestedSelectorsDecline\OwnGroupBy::groupBy is incorrect, got %s
LessSpecificImplementedReturnType on line %d: The inherited return type %s for Illuminate\Support\Collection::groupBy is more specific than the implemented return type for App\Sandbox\GroupByNestedSelectorsDecline\GroupsItself::groupby 'App\Sandbox\GroupByNestedSelectorsDecline\TraitGroupBy&static'
LessSpecificImplementedReturnType on line %d: The inherited return type %s for Illuminate\Support\Enumerable::groupBy is more specific than the implemented return type for App\Sandbox\GroupByNestedSelectorsDecline\GroupsItself::groupby 'App\Sandbox\GroupByNestedSelectorsDecline\TraitGroupBy&static'
MissingOverrideAttribute on line %d: Method App\Sandbox\GroupByNestedSelectorsDecline\OwnNewInstance::newinstance should have the "Override" attribute
TooManyTemplateParams on line %d: App\Sandbox\GroupByNestedSelectorsDecline\OwnMap<%s> has too many template params, expecting 0
