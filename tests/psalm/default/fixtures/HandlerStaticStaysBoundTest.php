<?php declare(strict_types=1);

namespace App\Sandbox\HandlerStaticStaysBound;

use App\Models\CollectionGroupingModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

// A handler answering `static` binds it to the receiver, like Psalm does for a declared `@return static`.
// Left unbound, the `&static` of the answer binds again to the receiver of every later call once the value
// sits in a template argument, and the type doubles per call.

/**
 * Covariant, so that Psalm never opens T as a type variable: a `static` in one does not bind again, and would hide the bug.
 *
 * @template-covariant T
 */
final class Box
{
    /** @return self<T> */
    public function same(): self
    {
        return $this;
    }
}

/**
 * @template T
 * @param T $_value
 * @return Box<T>
 */
function box(mixed $_value): Box
{
    return new Box();
}

// A plain receiver gets the plain class, as core does for `map()`: only a late static receiver keeps `&static`.

/** @param Collection<int, string|null> $c */
function filter(Collection $c): void
{
    $_filtered = box($c->filter())->same()->same();
    assertType('Box<Collection<int, non-falsy-string>>', $_filtered);
}

/** @param Collection<int, list<int>> $c */
function flatten(Collection $c): void
{
    $_collapsed = box($c->collapse())->same()->same();
    assertType('Box<Collection<int, int>>', $_collapsed);

    $_flattened = box($c->flatten(1))->same()->same();
    assertType('Box<Collection<int, int>>', $_flattened);
}

/** @param Collection<string, CollectionGroupingModel> $items */
function groupBy(Collection $items): void
{
    $_grouped = box($items->groupBy('foreign_id'))->same()->same();
    assertType('Box<Collection<int, Collection<int, CollectionGroupingModel>>>', $_grouped);

    $_keyed = box($items->keyBy('foreign_id'))->same()->same();
    assertType('Box<Collection<int, CollectionGroupingModel>>', $_keyed);
}

/** @param Collection<int, int> $c */
function when(Collection $c): void
{
    $_when = box($c->when(true, fn () => 1))->same()->same();
    assertType('Box<1|Collection<int, int>>', $_when);
}

function make(): void
{
    $_made = box(Collection::make('a'))->same()->same();
    assertType('Box<Collection<0, \'a\'>>', $_made);
}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends Collection<TKey, TValue>
 */
class Items extends Collection
{
    /** @param self<TKey, TValue|null> $other */
    public function filledOf(self $other): static // error: MoreSpecificReturnType "The declared return type 'App\Sandbox\HandlerStaticStaysBound\Items&static' for App\Sandbox\HandlerStaticStaysBound\Items::filledOf is more specific than the inferred return type 'App\Sandbox\HandlerStaticStaysBound\Items<TKey:App\Sandbox\HandlerStaticStaysBound\Items as array-key, TValue:App\Sandbox\HandlerStaticStaysBound\Items as mixed>'"
    {
        // `$other` may be another subclass than `static`, so its plain answer is not this `static`.
        return $other->filter(); // error: LessSpecificReturnStatement "The type 'App\Sandbox\HandlerStaticStaysBound\Items<TKey:App\Sandbox\HandlerStaticStaysBound\Items as array-key, TValue:App\Sandbox\HandlerStaticStaysBound\Items as mixed>' is more general than the declared return type 'App\Sandbox\HandlerStaticStaysBound\Items&static' for App\Sandbox\HandlerStaticStaysBound\Items::filledOf"
    }

    /** @param self<TKey, TValue> $other */
    public function whenOf(self $other): static|int // error: MoreSpecificReturnType "The declared return type 'App\Sandbox\HandlerStaticStaysBound\Items&static|int' for App\Sandbox\HandlerStaticStaysBound\Items::whenOf is more specific than the inferred return type '1|(App\Sandbox\HandlerStaticStaysBound\Items<TKey:App\Sandbox\HandlerStaticStaysBound\Items as array-key, TValue:App\Sandbox\HandlerStaticStaysBound\Items as mixed>)'"
    {
        return $other->when(true, fn (): int => 1); // error: LessSpecificReturnStatement "The type '1|(App\Sandbox\HandlerStaticStaysBound\Items<TKey:App\Sandbox\HandlerStaticStaysBound\Items as array-key, TValue:App\Sandbox\HandlerStaticStaysBound\Items as mixed>)' is more general than the declared return type 'App\Sandbox\HandlerStaticStaysBound\Items&static|int' for App\Sandbox\HandlerStaticStaysBound\Items::whenOf"
    }

    // Only a receiver proven plain gets the plain class. Everything else is not proven, so it keeps `&static`:
    // `self::`/`parent::`/`$this::` forward the late static binding, and a `static<...>` value is the late static class.

    /** @param static<int, string|null> $s */
    public function filterBound(self $s): void
    {
        $_filtered = box($s->filter())->same()->same();
        assertType('Box<Items<int, non-falsy-string>&static>', $_filtered);
    }

    /** @param static<int, list<int>> $s */
    public function flattenBound(self $s): void
    {
        $_collapsed = box($s->collapse())->same()->same();
        assertType('Box<Items<int, int>&static>', $_collapsed);

        $_flattened = box($s->flatten(1))->same()->same();
        assertType('Box<Items<int, int>&static>', $_flattened);
    }

    /** @param static<string, CollectionGroupingModel> $s */
    public function groupByBound(self $s): void
    {
        $_grouped = box($s->groupBy('foreign_id'))->same()->same();
        assertType('Box<Items<int, Items<int, CollectionGroupingModel>&static>&static>', $_grouped);

        $_keyed = box($s->keyBy('foreign_id'))->same()->same();
        assertType('Box<Items<int, CollectionGroupingModel>&static>', $_keyed);
    }

    // `when()` answers the receiver unioned with the callback result; the union keeps the late static marker.
    /** @param static<int, int> $s */
    public function whenBound(self $s): void
    {
        $_when = box($s->when(true, fn () => 1))->same()->same();
        assertType('Box<1|Items<int, int>&static>', $_when);
    }

    public function makeForwarded(): void
    {
        $_static = box(static::make('a'))->same()->same();
        assertType('Box<Items<0, \'a\'>&static>', $_static);

        $_self = box(self::make('a'))->same()->same();
        assertType('Box<Items<0, \'a\'>&static>', $_self);

        $_parent = box(parent::make('a'))->same()->same();
        assertType('Box<Items<0, \'a\'>&static>', $_parent);

        $_this = box($this::make('a'))->same()->same();
        assertType('Box<Items<0, \'a\'>&static>', $_this);
    }

    /** @param static<int, string|null> $s */
    public function returnFilterBound(self $s): static
    {
        return $s->filter();
    }

    /** @param static<int, list<int>> $s */
    public function returnCollapseBound(self $s): static
    {
        return $s->collapse();
    }

    /** @param static<string, CollectionGroupingModel> $s */
    public function returnGroupByBound(self $s): static
    {
        return $s->groupBy('foreign_id');
    }

    /** @param static<string, CollectionGroupingModel> $s */
    public function returnKeyByBound(self $s): static
    {
        return $s->keyBy('foreign_id');
    }

    public function returnStaticMake(): static
    {
        return static::make('a');
    }

    public function returnSelfMake(): static
    {
        return self::make('a');
    }

    public function returnParentMake(): static
    {
        return parent::make('a');
    }

    public function returnThisMake(): static
    {
        return $this::make('a');
    }

    public function returnClassStringMake(): static
    {
        $class = static::class;

        return $class::make('a');
    }

    public function returnNewStaticMake(): static
    {
        return (clone $this)::make('a');
    }

    /** @param static<int, string|null>|static<string, string|null> $s */
    public function returnUnion(self $s): static
    {
        return $s->filter();
    }

    /**
     * @template T of static<int, string|null>
     * @param T $s
     */
    public function returnTemplate(self $s): static
    {
        return $s->filter();
    }

    /** @psalm-if-this-is Collection<int, string|null> */
    public function returnRefinedThis(): static
    {
        return $this->filter();
    }

    public function returnWhenThis(): static|int
    {
        return $this->when(true, fn (): int => 1);
    }

    /** @param static<int, int> $s */
    public function returnWhenBound(self $s): static|int
    {
        return $s->when(true, fn (): int => 1);
    }


    /** @param static<int, string|null>|static<string, string|null> $s */
    public function unionReceiver(self $s): void
    {
        $_filtered = box($s->filter())->same()->same();
        assertType('Box<Items<int, non-falsy-string>&static|Items<string, non-falsy-string>&static>', $_filtered);
    }

    /**
     * @template T of static<int, string|null>
     * @param T $s
     */
    public function templateReceiver(self $s): void
    {
        $_filtered = box($s->filter())->same()->same();
        assertType('Box<Items<int, non-falsy-string>&static>', $_filtered);
    }

    /** @psalm-if-this-is Collection<int, string|null> */
    public function refinedThis(): void
    {
        $_filtered = box($this->filter())->same()->same();
        assertType('Box<Items<int, non-falsy-string>&static>', $_filtered);
    }

    /** @psalm-if-this-is Collection<int, int> */
    public function whenRefinedThis(): void
    {
        $_when = box($this->when(true, fn () => 1))->same()->same();
        // assertType() cannot write this type here: `static` in it would be this class.
        $_w = [$_when];
        /** @psalm-trace $_w */ // error: Trace "$_w: list{App\Sandbox\HandlerStaticStaysBound\Box<1|Illuminate\Support\Collection<int, int>&static>}"
    }
}

final class User extends Model
{
    use HasFactory;
}

/** @extends Factory<User> */
class F extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }

    public function change(): static
    {
        $this->count = 2;

        return $this;
    }
}

function factoryCount(): void
{
    $_changed = box(F::new()->state([])->change())->same()->same();
    assertType('Box<F<int<2, max>|null>>', $_changed);
}
?>
