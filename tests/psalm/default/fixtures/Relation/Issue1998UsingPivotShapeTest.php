<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox\UsingPivotShape;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\Pivot;
use function Psalm\Testing\assertType;

/**
 * `using(X::class)` + `withPivot()` / `withTimestamps()` refines the custom pivot to `X&object{col: T}` (#1998),
 * whatever the call order. Psalm reads a native or provider-backed property before an object shape but an
 * `@property`-only column from the shape, so each column carries X's own answer. Inline classes are never in
 * the model registry here: past a native property or an `@property`, a column reads `mixed`.
 */
class User extends Model {}

class Plain extends Pivot {}

/** @property int $role */
class Described extends Pivot {}

class Native extends Pivot
{
    public ?string $label = null;

    protected function getScoreAttribute(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}

class OddDates extends Pivot
{
    /** @return list<string> */
    #[\Override]
    public function getDates(): array
    {
        return ['seen_at'];
    }
}

class TaggedPivot extends MorphPivot {}

/**
 * @property-read static $peer
 * @property-read self $me
 * @property-read list<static> $peers
 */
class Relative extends Pivot {}

/**
 * @property-read 'static' $mode
 * @property-read object{static: int} $box
 */
class Literal extends Pivot {}

/** @template T of Model */
class GenericMembership extends Pivot {}

class Team extends Model
{
    // Issue reproducer.
    /** @return BelongsToMany<User, self, Described&object{role: int}, 'pivot'> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(Described::class)->withPivot('role');
    }

    public function order(): void
    {
        $_first = $this->belongsToMany(User::class)->using(Plain::class)->withPivot('role');
        assertType('BelongsToMany<User, Team&static, Plain&object{role:mixed}, \'pivot\'>', $_first);

        $_last = $this->belongsToMany(User::class)->withPivot('role')->using(Plain::class);
        assertType('BelongsToMany<User, Team&static, Plain&object{role:mixed}, \'pivot\'>', $_last);

        $_accumulated = $this->belongsToMany(User::class)->withPivot('a')->using(Plain::class)->where('x', 1)->withPivot('b', 'a');
        assertType('BelongsToMany<User, Team&static, Plain&object{a:mixed, b:mixed}, \'pivot\'>', $_accumulated);

        // The outermost using() runs last and wins.
        $_outer = $this->belongsToMany(User::class)->using(Plain::class)->withPivot('role')->using(Described::class);
        assertType('BelongsToMany<User, Team&static, Described&object{role:int}, \'pivot\'>', $_outer);

        $_morph = $this->morphToMany(User::class, 'taggable')->using(TaggedPivot::class)->withPivot('weight');
        assertType('\Illuminate\Database\Eloquent\Relations\MorphToMany<User, Team&static, TaggedPivot&object{weight:mixed}, \'pivot\'>', $_morph);

        $_explicit_pivot = $this->belongsToMany(User::class)->using(Pivot::class)->withPivot('role');
        assertType('BelongsToMany<User, Team&static, Pivot&object{role:mixed}, \'pivot\'>', $_explicit_pivot);

        $_stamps = $this->belongsToMany(User::class)->using(Plain::class)->withTimestamps();
        assertType('BelongsToMany<User, Team&static, Plain&object{created_at:mixed, updated_at:mixed}, \'pivot\'>', $_stamps);

        $_no_columns = $this->belongsToMany(User::class)->using(Plain::class);
        assertType('BelongsToMany<User, Team&static, Plain, \'pivot\'>', $_no_columns);
    }

    public function owns(): void
    {
        // `@property` only: the shape is what Psalm reads, so it carries the declared type.
        $_property = $this->belongsToMany(User::class)->using(Described::class)->withPivot('role', 'other');
        assertType('BelongsToMany<User, Team&static, Described&object{role:int, other:mixed}, \'pivot\'>', $_property);

        // A native property keeps its declared type; the accessor is unproven without the registry.
        $_native = $this->belongsToMany(User::class)->using(Native::class)->withPivot('label', 'score');
        assertType('BelongsToMany<User, Team&static, Native&object{label:null|string, score:mixed}, \'pivot\'>', $_native);

        // A class that may convert dates its own way proves no raw column type.
        $_odd = $this->belongsToMany(User::class)->withPivot('seen_at', 'note')->using(OddDates::class);
        assertType('BelongsToMany<User, Team&static, OddDates&object{seen_at:mixed, note:mixed}, \'pivot\'>', $_odd);
    }

    public function relative(): void
    {
        // Relative types are bound to the pivot class, as a direct read binds them; unbound they never settle.
        $_relative = $this->belongsToMany(User::class)->using(Relative::class)->withPivot('peer', 'me', 'peers');
        assertType('BelongsToMany<User, Team&static, Relative&object{peer:Relative, me:Relative, peers:list<Relative>}, \'pivot\'>', $_relative);

        $_relative_read = $_relative->first()?->pivot->peer;
        assertType('Relative|null', $_relative_read);

        // Text that merely looks relative is no relative type: a literal and a shape key keep their types.
        $_literal = $this->belongsToMany(User::class)->using(Literal::class)->withPivot('mode', 'box');
        assertType('BelongsToMany<User, Team&static, Literal&object{mode:\'static\', box:object{static:int}}, \'pivot\'>', $_literal);

        // A templated pivot class would lose its parameters when rebuilt from its name: declined.
        $_generic_first = $this->belongsToMany(User::class)->using(GenericMembership::class)->withPivot('role');
        assertType('BelongsToMany<User, Team&static, GenericMembership, \'pivot\'>', $_generic_first);

        $_generic_last = $this->belongsToMany(User::class)->withPivot('role')->using(GenericMembership::class);
        assertType('BelongsToMany<User, Team&static, GenericMembership, \'pivot\'>', $_generic_last);
    }

    /** @param class-string<Plain> $class */
    public function dynamic(string $class): void
    {
        // A non-literal using() leaves the pivot class unknown: the chain is not visible, the slot is what it is.
        $_dynamic = $this->belongsToMany(User::class)->using($class)->withPivot('role');
        assertType('BelongsToMany<User, Team&static, Plain&object{role:mixed}, \'pivot\'>', $_dynamic);

        // The outermost using() wins even when it is the dynamic one.
        $_dynamic_outer = $this->belongsToMany(User::class)->using(Described::class)->withPivot('role')->using($class);
        assertType('BelongsToMany<User, Team&static, Plain, \'pivot\'>', $_dynamic_outer);
    }
}

/** @param BelongsToMany<User, Team, GenericMembership<User>, 'pivot'> $relation */
function hidden_generic_receiver(BelongsToMany $relation): void
{
    $_hidden_generic = $relation->withPivot('role');
    assertType('BelongsToMany<User, Team, GenericMembership<User>, \'pivot\'>', $_hidden_generic);
}

/** @param BelongsToMany<User, Team, Described, 'pivot'> $relation */
function hidden_receiver(BelongsToMany $relation): void
{
    // The receiver's chain is not visible, but its slot is exactly one custom pivot: its own types only.
    $_hidden = $relation->withPivot('role', 'other');
    assertType('BelongsToMany<User, Team, Described&object{role:int, other:mixed}, \'pivot\'>', $_hidden);

    $_hidden_stamps = $relation->withTimestamps();
    assertType('BelongsToMany<User, Team, Described&object{created_at:mixed, updated_at:mixed}, \'pivot\'>', $_hidden_stamps);

    // using() on a hidden receiver is declined: the stub result.
    $_using_hidden = $relation->using(Plain::class);
    assertType('BelongsToMany<User, Team, Plain, \'pivot\'>', $_using_hidden);
}
?>
