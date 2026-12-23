<?php declare(strict_types=1);

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

final class PropFetchItem
{
    public int $id = 0;
    public int $n = 1;
    public string $name = '';
    public bool $flag = true;
    public ?PropFetchItem $parent = null;
}

final class PropFetchNilItem
{
    public null $nil = null;
}

final class PropFetchChild
{
    public function number(): int
    {
        return 1;
    }
}

final class PropFetchParent
{
    public function __construct(public PropFetchChild $child) {}
}

/**
 * @template K of array-key
 * @template V
 * @extends Collection<K, V>
 */
final class PropFetchGenericBag extends Collection {}

final class PropFetchHolder
{
    /** @param Collection<int, PropFetchItem> $items */
    public function __construct(public Collection $items) {}
}

/**
 * @param Collection<int, array{n: int}>|null $c
 * @return Collection<int, array{n: int}>|null
 */
function propFetchNullableIdentity(?Collection $c): ?Collection
{
    return $c;
}

/**
 * A property fetched through a higher-order proxy is typed as Laravel's `__get()` returns it:
 * `$c->map->id` ≡ `$c->map(fn ($v) => $v->id)` (#2176).
 */
final class HigherOrderProxyPropertyFetchTest
{
    /**
     * @param Collection<int, Customer> $c
     * @param Collection<int, PropFetchItem> $p
     */
    public function supportCollection(Collection $c, Collection $p): void
    {
        $_map = $c->map->id;
                                                                      
        $_magic = $c->map->primary_vehicle; \Psalm\Testing\assertType('Collection<int, string>', $_map);
                                                                              
        $_relation = $c->map->vehicles; \Psalm\Testing\assertType('Collection<int, Vehicle|null>', $_magic);
                                                                                                     
        $_filter = $p->filter->flag; \Psalm\Testing\assertType('Collection<int, EloquentCollection<int, Vehicle>>', $_relation);
                                                                                
        $_sortBy = $p->sortBy->name; \Psalm\Testing\assertType('Collection<int, PropFetchItem>', $_filter);
                                                                                
        $_contains = $p->contains->flag; \Psalm\Testing\assertType('Collection<int, PropFetchItem>', $_sortBy);
                                                        
        $_sum = $p->sum->n; \Psalm\Testing\assertType('bool', $_contains);
                                                        
        $_avg = $p->avg->n; \Psalm\Testing\assertType('float|int', $_sum);
                                                             
        $_percentage = $p->percentage->flag; \Psalm\Testing\assertType('float|int|null', $_avg);
                                                                
        $_first = $p->first->parent; \Psalm\Testing\assertType('float|null', $_percentage);
                                                                   
        $_last = $p->last->flag; \Psalm\Testing\assertType('PropFetchItem|null', $_first);
                                                                  
        $_max = $p->max->n; \Psalm\Testing\assertType('PropFetchItem|null', $_last);
                                                       
        $_min = $p->min->name; \Psalm\Testing\assertType('int|null', $_max);
                                                          
        $_flatMap = $p->flatMap->name; \Psalm\Testing\assertType('null|string', $_min);
                                                                               
        $_groupBy = $p->groupBy->name; \Psalm\Testing\assertType('Collection<array-key, mixed>', $_flatMap);
                                                                                                        
        $_partition = $p->partition->flag; \Psalm\Testing\assertType('Collection<array-key, Collection<int, PropFetchItem>>', $_groupBy);
                                                                                                    
        $_keyBy = $p->keyBy->name; \Psalm\Testing\assertType('Collection<int, Collection<int, PropFetchItem>>', $_partition);
                                                                                      \Psalm\Testing\assertType('Collection<array-key, PropFetchItem>', $_keyBy);
    }

    /** @param PropFetchGenericBag<string, PropFetchItem> $bag */
    public function genericSubclass(PropFetchGenericBag $bag): void
    {
        $_map = $bag->map->n;
                                                                                \Psalm\Testing\assertType('PropFetchGenericBag<string, int>', $_map);
    }

    /** @param LazyCollection<string, PropFetchItem> $l */
    public function lazyCollection(LazyCollection $l): void
    {
        $_map = $l->map->name;
                                                                             
        $_filter = $l->filter->flag; \Psalm\Testing\assertType('LazyCollection<string, string>', $_map);
                                                                                       
        $_every = $l->every->flag; \Psalm\Testing\assertType('LazyCollection<string, PropFetchItem>', $_filter);
                                                     
        $_all = $l->map->name->all(); \Psalm\Testing\assertType('bool', $_every);
                                                                     \Psalm\Testing\assertType('array<string, string>', $_all);
    }

    /** @param EloquentCollection<int, Customer> $e */
    public function eloquentCollection(EloquentCollection $e): void
    {
        $_map = $e->map->id;
                                                                      
        $_reject = $e->reject->id; \Psalm\Testing\assertType('Collection<int, string>', $_map);
                                                                                   
        $_partition = $e->partition->id; \Psalm\Testing\assertType('EloquentCollection<int, Customer>', $_reject);
                                                                                                        \Psalm\Testing\assertType('Collection<int, EloquentCollection<int, Customer>>', $_partition);
    }

    /** @param list<Customer> $customers */
    public function issueRepro(array $customers): void
    {
        $_ids = collect($customers)->map->id->all();
                                                                         
        Customer::query()->whereIn('id', collect($customers)->map->id->all())->get(); \Psalm\Testing\assertType('array<int<0, max>, string>', $_ids);
    }

    /**
     * Psalm analyses the fetch again for a `foreach` (`getIterator()`) or an ArrayAccess read (`offsetGet()`); a
     * receiver without a scope key (a call) must still be wrapped once.
     *
     * @param list<array{id: int}> $raw
     * @param list<PropFetchItem> $objs
     */
    public function reanalysedFetches(array $raw, array $objs): int
    {
        foreach (collect($raw)->map->id as $arrayId) {
                                                         
            echo $arrayId; \Psalm\Testing\assertType('int', $arrayId);
        }

        foreach (Customer::all()->map->primary_vehicle as $vehicle) {
                                                                  
            echo $vehicle !== null && $vehicle->exists ? 'y' : 'n'; \Psalm\Testing\assertType('Vehicle|null', $vehicle);
        }

        $_offset = collect($raw)->map->id[0];
                                                     

        $sum = 0; \Psalm\Testing\assertType('int', $_offset);
        foreach (collect($objs)->map->n as $n) {
            $sum += $n;
        }

        return $sum;
    }

    /**
     * A re-analysed fetch behind `?->` keeps the receiver's null outside the items.
     *
     * @param Collection<int, array{n: int}>|null $c
     */
    public function reanalysedNullsafeFetches(?Collection $c): int
    {
        $sum = 0;
        $direct = $c?->map->n;
        foreach ($direct ?? [] as $n) {
            $sum += $n;
        }

        $viaCall = propFetchNullableIdentity($c)?->map->n;
        foreach ($viaCall ?? [] as $n) {
            $sum += $n;
        }

        return $sum;
    }

    /**
     * Inside `??`, a nullable receiver's null is the fetch's own: the default stays reachable.
     *
     * @param Collection<int, PropFetchItem>|null $nc
     */
    public function nullableReceiverInsideCoalesce(?Collection $nc, ?PropFetchHolder $holder, Vehicle $vehicle): void
    {
        $_n = $nc->map->n ?? 0;
                                                                        
        $_items = $holder->items->map->n ?? 'none'; \Psalm\Testing\assertType('0|Collection<int, int|null>', $_n);
                                                                                 
        $_ids = $vehicle->customer->vehicles->map->id ?? []; \Psalm\Testing\assertType('\'none\'|Collection<int, int|null>', $_items);
    }

    /**
     * Psalm reaches the proxy's `__get` when no item declares the property (array items, an item union, an
     * undefined property): the same mapping, wrapped once. `__get` has no item type for an object union, so its
     * value stays mixed.
     *
     * @param Collection<int, array{id: int}> $a
     * @param Collection<int, PropFetchItem|Customer> $u
     * @param Collection<int, PropFetchItem> $p
     */
    public function magicGetPath(Collection $a, Collection $u, Collection $p): void
    {
        $_array = $a->map->id;
                                                                     
        $_filtered = $a->filter->id; \Psalm\Testing\assertType('Collection<int, int>', $_array);
                                                                                   
        $_union = $u->map->id; \Psalm\Testing\assertType('Collection<int, array{id: int}>', $_filtered);
                                                                       
        $_undefined = $p->map->undefined_thing; \Psalm\Testing\assertType('Collection<int, mixed>', $_union);
                                                                            \Psalm\Testing\assertType('Collection<int, mixed>', $_undefined);
    }

    /** @param Collection<int, PropFetchItem>|null $nullable */
    public function nullsafeReceiver(?Collection $nullable): void
    {
        $_n = $nullable?->map->n;
                                                                      
        $_parent = $nullable?->map->parent; \Psalm\Testing\assertType('Collection<int, int>|null', $_n);
                                                                                          
        $_first = $nullable?->first->n; \Psalm\Testing\assertType('Collection<int, PropFetchItem|null>|null', $_parent);
                                                                   
        $_count = $nullable?->map->parent->count(); \Psalm\Testing\assertType('PropFetchItem|null', $_first);
                                                                  \Psalm\Testing\assertType('int<0, max>|null', $_count);
    }

    /**
     * A nullable receiver's null stays outside the collection on the `__get` path too.
     *
     * @param Collection<int, array{id: int}>|null $arrays
     */
    public function nullsafeReceiverWithArrayItems(?Collection $arrays): void
    {
        $_n = $arrays?->map->id;
                                                                      
        $_filter = $arrays?->filter->id; \Psalm\Testing\assertType('Collection<int, int>|null', $_n);
                                                                                      
        $_count = $_n->count(); \Psalm\Testing\assertType('Collection<int, array{id: int}>|null', $_filter); // error: PossiblyNullReference "Cannot call method count on possibly null value"
    }

    /**
     * A null item value is a value like any other: the collection operation still decides the result.
     *
     * @param Collection<int, PropFetchNilItem> $nils
     * @param Collection<int, PropFetchNilItem>|null $nullable
     * @param LazyCollection<int, array{nil: null}> $arrays
     */
    public function nullItemValues(Collection $nils, ?Collection $nullable, LazyCollection $arrays): void
    {
        $_map = $nils->map->nil;
                                                                    
        $_filter = $nils->filter->nil; \Psalm\Testing\assertType('Collection<int, null>', $_map);
                                                                                   
        $_contains = $nils->contains->nil; \Psalm\Testing\assertType('Collection<int, PropFetchNilItem>', $_filter);
                                                        
        $_all = $nils->map->nil->all(); \Psalm\Testing\assertType('bool', $_contains);
                                                               
        $_nullsafe = $nullable?->map->nil; \Psalm\Testing\assertType('array<int, null>', $_all);
                                                                              
        $_array = $arrays->map->nil; \Psalm\Testing\assertType('Collection<int, null>|null', $_nullsafe);
                                                                           \Psalm\Testing\assertType('LazyCollection<int, null>', $_array);
    }

    /**
     * Without `__isset()` on the proxy, PHP reads a fetch through `__get` everywhere except as the direct operand of
     * isset()/empty()/unset(): the left side of `??`, and a fetch behind an array dim or a method call, are wrapped.
     * The reports below are true positives: `all()`, `number()` and the collection are never null.
     *
     * @param Collection<int, PropFetchItem> $p
     * @param Collection<int, PropFetchParent> $parents
     */
    public function evaluatedFetchesInsideIssetAndCoalesce(Collection $p, Collection $parents): void
    {
        $_all = $p->map->id->all() ?? []; // error: RedundantConditionGivenDocblockType "Docblock-defined type array<int, int> for $p->map->id->all() is never null", DocblockTypeContradiction "Cannot resolve types for $p->map->id->all() - docblock-defined type array<int, int> does not contain null"
                                                              
        $_first = $p->map->n->first() ?? 0; \Psalm\Testing\assertType('array<int, int>', $_all);
                                                    
        $_empty = empty($p->keyBy->name->all()); \Psalm\Testing\assertType('int', $_first);
        $_after = $p->keyBy->name;
                                                                                     
        $_number = $parents->map->child[0]->number() ?? 0; \Psalm\Testing\assertType('Collection<array-key, PropFetchItem>', $_after); // error: RedundantCondition "Type int for $parents->map->child[0]->number() is never null", TypeDoesNotContainNull "Cannot resolve types for $parents->map->child[0]->number() - int does not contain null"
                                                     
        unset($p->filter->n->all()[0]); \Psalm\Testing\assertType('int', $_number);
        $_afterUnset = $p->filter->n;
                                                                                    
        $_coalesce = $p->sortBy->parent ?? 'x'; \Psalm\Testing\assertType('Collection<int, PropFetchItem>', $_afterUnset); // error: RedundantCondition "Type Illuminate\Support\Collection<int, PropFetchItem> for $p->sortBy->parent is always isset", TypeDoesNotContainType "Cannot resolve types for $p->sortBy->parent with type Illuminate\Support\Collection<int, PropFetchItem> and !isset assertion"
                                                                                       \Psalm\Testing\assertType('\'x\'|Collection<int, PropFetchItem>', $_coalesce);
    }

    /**
     * A re-read takes Psalm's scope entry, which holds the wrapped type: not wrapped twice, and narrowable.
     *
     * @param Collection<int, PropFetchItem> $p
     */
    public function scopedReads(Collection $p): void
    {
        $_once = $p->map->n;
        $_twice = $p->map->n;
                                                                     
        if ($p->max->n !== null) {
            $_narrowed = $p->max->n;
                                                            \Psalm\Testing\assertType('int', $_narrowed);
        } \Psalm\Testing\assertType('Collection<int, int>', $_twice);
    }

    /**
     * A nullsafe OUTER fetch on the never-null proxy resolves like the plain fetch, without a dead short-circuit
     * null (vimeo/psalm#13936).
     *
     * @param Collection<int, PropFetchItem> $p
     */
    public function nullsafeOuterFetch(Collection $p): void
    {
        $_parent = $p->map?->parent; // error: RedundantCondition "Type Illuminate\Support\HigherOrderCollectionProxy<'map', PropFetchItem, Illuminate\Support\Collection<int, PropFetchItem>> for $p->map is never null", TypeDoesNotContainNull "Illuminate\Support\HigherOrderCollectionProxy<'map', PropFetchItem, Illuminate\Support\Collection<int, PropFetchItem>> does not contain null"
                                                                                      \Psalm\Testing\assertType('Collection<int, PropFetchItem|null>', $_parent);
    }
}
?>
