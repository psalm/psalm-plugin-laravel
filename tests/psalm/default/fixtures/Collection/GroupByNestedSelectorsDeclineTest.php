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
    /** @return static */ // error: LessSpecificImplementedReturnType "for Illuminate\Support\Collection::groupBy is more specific than the implemented return type for App\Sandbox\GroupByNestedSelectorsDecline\GroupsItself::groupBy 'App\Sandbox\GroupByNestedSelectorsDecline\TraitGroupBy&static'", LessSpecificImplementedReturnType "for Illuminate\Support\Enumerable::groupBy is more specific than the implemented return type for App\Sandbox\GroupByNestedSelectorsDecline\GroupsItself::groupBy 'App\Sandbox\GroupByNestedSelectorsDecline\TraitGroupBy&static'"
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
                                                                                                        \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_narrowed);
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
                                                                                                 

    $_object = $rules->groupBy([$selector, 'method']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_static);
                                                                                                 

    $_suffix = $rules->groupBy(['n', Selector::class, 'key']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_object);
                                                                                                 

    $_closureMethod = $rules->groupBy([static fn (Rule $rule): int => $rule->n, 'call']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_suffix);
                                                                                                        

    $_lateStatic = $rules->groupBy(['n', 'static', 'map']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_closureMethod);
                                                                                                     

    // `str` is the `Str` facade alias, so `['str', 'lower']` is a callable.
    $_alias = $rules->groupBy(['type', 'str', 'lower']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_lateStatic);
                                                                                                

    // A `callable` value may be a string naming a method of `Closure`.
    $_closureCallable = $rules->groupBy([static fn (Rule $rule): int => $rule->n, $callable]); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_alias);
                                                                                                          

    $_customSuffix = $custom->groupBy(['n', Selector::class, 'key']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_closureCallable);
                                                                                                        \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_customSuffix);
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
                                                                                               

    $_customList = $custom->groupBy($list); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_list);
                                                                                                     

    $_map = $rules->groupBy($map); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_customList);
                                                                                              

    $_keyed = $rules->groupBy(['a' => 'type', 'b' => 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_map);
                                                                                                

    $_optional = $rules->groupBy($optional); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_keyed);
                                                                                                   

    $_dynamicFirst = $rules->groupBy([$dynamic, 'type']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_optional);
                                                                                                       

    $_empty = $rules->groupBy([]); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_dynamicFirst);
                                                                                                

    $_customEmpty = $custom->groupBy([]); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_empty);
                                                                                                      

    $_unpacked = $custom->groupBy(...$args); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_customEmpty);
                                                               \Psalm\Testing\assertType('RuleCollection', $_unpacked);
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
                                                     

    $_trait = $trait->groupBy('type'); \Psalm\Testing\assertType('OwnGroupBy', $_own);
                                                         

    $_newInstance = $newInstance->groupBy('type'); \Psalm\Testing\assertType('TraitGroupBy', $_trait);
                                                                 

    // A single level never runs through map(): only the nested form declines.
    $_mapSingle = $map->groupBy('type'); \Psalm\Testing\assertType('OwnNewInstance', $_newInstance);
                                                                              

    $_mapNested = $map->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, OwnMap>', $_mapSingle);
                                                                                                    

    // Eloquent's nested map() decides `toBase()` through contains(), and `toBase()` reads all().
    $_toBaseSingle = $toBase->groupBy('foreign_id'); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_mapNested);
                                                                                      

    $_toBaseNested = $toBase->groupBy(['foreign_id', 'active']); \Psalm\Testing\assertType('EloquentCollection<int, OwnToBase>', $_toBaseSingle);
                                                                                                       

    $_containsNested = $contains->groupBy(['foreign_id', 'active']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_toBaseNested);
                                                                                                         

    $_allNested = $all->groupBy(['foreign_id', 'active']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_containsNested);
                                                                                                    

    // `$result->map->groupBy()` runs `__get()` and `map()`: an override, a `map` property or an alias of `map` changes it.
    $_magicGetNested = $magicGet->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_allNested);
                                                                                                         

    $_aliasedMap = $aliasedMap->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_magicGetNested);
                                                                                                     

    $_mapProperty = $mapProperty->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_aliasedMap);
                                                                                                      

    $_mapPropertySingle = $mapProperty->groupBy('type'); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_mapProperty);
                                                                                           

    $_useAsCallable = $useAsCallable->groupBy('type'); \Psalm\Testing\assertType('Collection<array-key, MapProperty>', $_mapPropertySingle);
                                                                     

    $_retriever = $retriever->groupBy('type'); \Psalm\Testing\assertType('OwnUseAsCallable', $_useAsCallable);
                                                                   \Psalm\Testing\assertType('OwnValueRetriever', $_retriever);
}

/**
 * @template C of Collection<int, Rule>
 * @param C $bound
 * @param Reversed<Rule, string> $reversed
 * @param Collection<int, Rule>&Reversed<Rule, int> $intersection
 * @param Collection<int, Rule>|Reversed<Rule, int> $mixedUnion
 * @param Collection<string, Rule>|RuleCollection $customUnion
 * @param Collection<*, Rule> $star
 */
function receivers(Collection $bound, Reversed $reversed, $intersection, $mixedUnion, $customUnion, Collection $star, MixinOwner $mixin): void
{
    // The provider runs for the mixin class, but `__call()` decides what comes back.
    $_mixin = $mixin->groupBy(['type', 'n']);
                                                                                                

    $_bound = $bound->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_mixin);
                                                                                                

    $_reversed = $reversed->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_bound);
                                                                                                   

    $_intersection = $intersection->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_reversed);
                                                                                                       

    $_mixedUnion = $mixedUnion->groupBy(['type', 'n']); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_intersection);
                                                                                                     

    // Each branch is answered for itself.
    $_customUnion = $customUnion->groupBy('type'); \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, mixed>>', $_mixedUnion);
                                                                                                                                     

    $_star = $star->groupBy(['type', 'n'], true); \Psalm\Testing\assertType('Collection<array-key, Collection<int, Rule>>|Collection<array-key, RuleCollection>', $_customUnion);
                                                                                                              \Psalm\Testing\assertType('Collection<array-key, Collection<array-key, Collection<*, Rule>>>', $_star);
}
?>
