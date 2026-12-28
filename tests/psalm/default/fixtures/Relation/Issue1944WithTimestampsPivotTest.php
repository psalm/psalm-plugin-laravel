<?php
// psalm-tester: requires php >=8.3
declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox\WithTimestampsPivot;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use function Psalm\Testing\assertType;

/**
 * `withTimestamps()` adds the created/updated columns Laravel selects to the pivot shape (#1944).
 * They read as the app's date type only where the pivot hydration provably casts them, else `mixed`.
 * Inline models have no migration here: every other column reads `mixed`.
 */
class User extends Model {}

class Team extends Model
{
    public function defaults(): void
    {
        $_default = $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
        assertType('BelongsToMany<User, Team&static, Pivot&object{role:mixed, created_at:\Illuminate\Support\Carbon|null, updated_at:\Illuminate\Support\Carbon|null}, \'pivot\'>', $_default);

        // Columns accumulate in call order, like Laravel's `pivotColumns`.
        $_first = $this->belongsToMany(User::class)->withTimestamps()->withPivot('role');
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:\Illuminate\Support\Carbon|null, updated_at:\Illuminate\Support\Carbon|null, role:mixed}, \'pivot\'>', $_first);

        $_twice = $this->belongsToMany(User::class)->withTimestamps()->withTimestamps('made_at');
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:\Illuminate\Support\Carbon|null, updated_at:\Illuminate\Support\Carbon|null, made_at:mixed}, \'pivot\'>', $_twice);

        $_morph = $this->morphToMany(User::class, 'taggable')->withTimestamps();
        assertType('MorphToMany<User, Team&static, MorphPivot&object{created_at:\Illuminate\Support\Carbon|null, updated_at:\Illuminate\Support\Carbon|null}, \'pivot\'>', $_morph);
    }

    public function explicitNames(): void
    {
        // The pivot casts the PARENT's created/updated names, not these: plain columns.
        $_named = $this->belongsToMany(User::class)->withTimestamps('made_at', 'changed_at');
        assertType('BelongsToMany<User, Team&static, Pivot&object{made_at:mixed, changed_at:mixed}, \'pivot\'>', $_named);

        $_named_args = $this->belongsToMany(User::class)->withTimestamps(updatedAt: 'changed_at');
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:\Illuminate\Support\Carbon|null, changed_at:mixed}, \'pivot\'>', $_named_args);

        // `false` disables the column (no column in either Laravel version), `null` is the default.
        $_disabled = $this->belongsToMany(User::class)->withTimestamps(false, 'changed_at');
        assertType('BelongsToMany<User, Team&static, Pivot&object{changed_at:mixed}, \'pivot\'>', $_disabled);

        $_null = $this->belongsToMany(User::class)->withTimestamps(null, 'changed_at');
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:\Illuminate\Support\Carbon|null, changed_at:mixed}, \'pivot\'>', $_null);

        // A dynamic name is unknown: only the other column is added.
        $_dynamic = $this->belongsToMany(User::class)->withTimestamps($this->dynamic(), 'changed_at');
        assertType('BelongsToMany<User, Team&static, Pivot&object{changed_at:mixed}, \'pivot\'>', $_dynamic);
    }

    public function declines(): void
    {
        $_off = $this->belongsToMany(User::class)->withTimestamps(false, false);
        assertType('BelongsToMany<User, Team&static, Pivot, \'pivot\'>', $_off);

        $_kept = $this->belongsToMany(User::class)->withPivot('role')->withTimestamps(false, false);
        assertType('BelongsToMany<User, Team&static, Pivot&object{role:mixed}, \'pivot\'>', $_kept);
    }

    public function unprovenLinks(): void
    {
        // when() returns the callback's relation, which may use another pivot class: names, but no dates.
        $_when = $this->belongsToMany(User::class)->when(true, fn () => $this->belongsToMany(User::class)->using(Pivot::class))->withTimestamps();
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:mixed, updated_at:mixed}, \'pivot\'>', $_when);

        $_unless = $this->belongsToMany(User::class)->unless(false, fn () => $this->belongsToMany(User::class))->withPivot('created_at');
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:mixed}, \'pivot\'>', $_unless);

        $_when_morph = $this->morphToMany(User::class, 'taggable')->when(true, fn () => $this->morphToMany(User::class, 'taggable')->using(MorphPivot::class))->withTimestamps();
        assertType('MorphToMany<User, Team&static, MorphPivot&object{created_at:mixed, updated_at:mixed}, \'pivot\'>', $_when_morph);

        // A query call and a pivot-preserving one: only the latter keeps the chain proven.
        $_where = $this->belongsToMany(User::class)->where('x', 1)->withTimestamps();
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:mixed, updated_at:mixed}, \'pivot\'>', $_where);

        // A class-string `$table` may name a pivot model: the refusal stands behind an unproven link too.
        $_class_table = $this->belongsToMany(User::class, Pivot::class)->where('active', true)->withPivot('role');
        assertType('BelongsToMany<User, Team&static, Pivot, \'pivot\'>', $_class_table);

        $_pivot_calls = $this->belongsToMany(User::class)->wherePivot('x', 1)->as('stamp')->orderByPivot('x')->withTimestamps();
        assertType('BelongsToMany<User, Team&static, Pivot&object{created_at:\Illuminate\Support\Carbon|null, updated_at:\Illuminate\Support\Carbon|null}, \'stamp\'>', $_pivot_calls);
    }

    private function dynamic(): string
    {
        return 'x';
    }
}

class Renamed extends Model
{
    public const string CREATED_AT = 'made_at';
    public const string UPDATED_AT = 'changed_at';

    public function gate(): void
    {
        // A plain pivot switches its casts on from its OWN `created_at`, not the parent's `made_at`.
        $_unprovable = $this->belongsToMany(User::class)->withTimestamps();
        assertType('BelongsToMany<User, Renamed&static, Pivot&object{made_at:mixed, changed_at:mixed}, \'pivot\'>', $_unprovable);

        $_opened = $this->belongsToMany(User::class)->withTimestamps()->withPivot('created_at');
        assertType('BelongsToMany<User, Renamed&static, Pivot&object{made_at:\Illuminate\Support\Carbon|null, changed_at:\Illuminate\Support\Carbon|null, created_at:mixed}, \'pivot\'>', $_opened);
    }
}

class NoCreatedAt extends Model
{
    public const null CREATED_AT = null;

    public function disabled(): void
    {
        // Laravel falls back to `created_at` for a disabled constant; only `updated_at` is a date.
        $_disabled = $this->belongsToMany(User::class)->withTimestamps();
        assertType('BelongsToMany<User, NoCreatedAt&static, Pivot&object{created_at:mixed, updated_at:\Illuminate\Support\Carbon|null}, \'pivot\'>', $_disabled);
    }
}

class Overridden extends Model
{
    #[\Override]
    public function getCreatedAtColumn(): string
    {
        return 'when_created';
    }

    public function unknown(): void
    {
        // The parent's names cannot be proven: explicit names only, and nothing when none is given.
        $_default = $this->belongsToMany(User::class)->withTimestamps();
        assertType('BelongsToMany<User, Overridden&static, Pivot, \'pivot\'>', $_default);

        $_explicit = $this->belongsToMany(User::class)->withTimestamps('made_at', 'changed_at');
        assertType('BelongsToMany<User, Overridden&static, Pivot&object{made_at:mixed, changed_at:mixed}, \'pivot\'>', $_explicit);
    }
}

/** @param BelongsToMany<User, Team, Pivot, 'pivot'> $relation */
function receiver_chain_is_hidden(BelongsToMany $relation): void
{
    // The slot may hide a using() pivot: names are known, the date casts are not provable.
    $_hidden = $relation->withTimestamps();
    assertType('BelongsToMany<User, Team, Pivot&object{created_at:mixed, updated_at:mixed}, \'pivot\'>', $_hidden);
}
?>
