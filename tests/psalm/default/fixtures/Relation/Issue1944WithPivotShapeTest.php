<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * `withPivot()` adds its literal columns to TPivotModel (#1944). Inline models have no migration here: every
 * column reads `mixed`, so a declared shape that types it is a coercion and not an invalid return type.
 */
class User extends Model {}

class Membership extends Pivot {}

class Team extends Model
{
    // Issue reproducer.
    /** @return BelongsToMany<User, self, Pivot&object{role: string}, 'pivot'> */ // error: MixedReturnTypeCoercion "The declared return type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot&object{role:string}, 'pivot'>' for Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team::members is more specific than the inferred return type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team&static, Illuminate\Database\Eloquent\Relations\Pivot&object{role:mixed, created_at:Illuminate\Support\Carbon|null, updated_at:Illuminate\Support\Carbon|null}, 'pivot'>'"
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps(); // error: MixedReturnTypeCoercion "The type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team&static, Illuminate\Database\Eloquent\Relations\Pivot&object{role:mixed, created_at:Illuminate\Support\Carbon|null, updated_at:Illuminate\Support\Carbon|null}, 'pivot'>' is more general than the declared return type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot&object{role:string}, 'pivot'>' for Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team::members"
    }

    /** @return MorphToMany<User, self, MorphPivot&object{role: string}, 'pivot'> */ // error: MixedReturnTypeCoercion "The declared return type 'Illuminate\Database\Eloquent\Relations\MorphToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\MorphPivot&object{role:string}, 'pivot'>' for Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team::taggedUsers is more specific than the inferred return type 'Illuminate\Database\Eloquent\Relations\MorphToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team&static, Illuminate\Database\Eloquent\Relations\MorphPivot&object{role:mixed}, 'pivot'>'"
    public function taggedUsers(): MorphToMany
    {
        return $this->morphedByMany(User::class, 'taggable')->withPivot('role'); // error: MixedReturnTypeCoercion "The type 'Illuminate\Database\Eloquent\Relations\MorphToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team&static, Illuminate\Database\Eloquent\Relations\MorphPivot&object{role:mixed}, 'pivot'>' is more general than the declared return type 'Illuminate\Database\Eloquent\Relations\MorphToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\MorphPivot&object{role:string}, 'pivot'>' for Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team::taggedUsers"
    }

    // A `$table` that may name a model class can switch the pivot class: decline.
    /** @return BelongsToMany<User, self, Pivot, 'pivot'> */
    public function viaPivotModel(): BelongsToMany
    {
        $relation = $this->belongsToMany(User::class, Membership::class)->withPivot('role');
        /** @psalm-trace $relation */

        return $relation; // error: Trace "$relation: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team&static, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>"
    }
}

/** @param BelongsToMany<User, Team, Pivot, 'pivot'> $relation */
function merges(BelongsToMany $relation): void
{
    $_merged = $relation->withPivot('a')->withPivot(['b'])->withPivot('a', 'c');
    /** @psalm-trace $_merged */

    // Forwarded builder calls and `$this` returns keep the refined slot; the receiver chain is hidden, so
    // `withTimestamps()` adds the parent's columns without proving the date casts.
    $_chained = $relation->withPivot('role')->where('active', true)->withTimestamps()->orderByPivot('role'); // error: Trace "$_merged: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot&object{a:mixed, b:mixed, c:mixed}, 'pivot'>"
    /** @psalm-trace $_chained */ // error: Trace "$_chained: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot&object{role:mixed, created_at:mixed, updated_at:mixed}, 'pivot'>"
}

/** @param BelongsToMany<User, Team, Pivot, 'pivot'> $relation */
function skips_dynamic_and_dotted(BelongsToMany $relation, string $column): void
{
    $_skipped = $relation->withPivot('ok', $column, 'team_user.x');
    /** @psalm-trace $_skipped */
    // Laravel reads only an array first argument.
    $_array_only = $relation->withPivot(['a'], 'b'); // error: Trace "$_skipped: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot&object{ok:mixed}, 'pivot'>"
    /** @psalm-trace $_array_only */
    // A dynamic first argument may be that array: nothing else is known.
    $_none = $relation->withPivot($column, 'ok'); // error: Trace "$_array_only: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot&object{a:mixed}, 'pivot'>"
    /** @psalm-trace $_none */
    // An unpacked item may overwrite a key, so the whole array is dropped.
    $_unpacked = $relation->withPivot(['key' => 'gone', ...['key' => 'present']]); // error: Trace "$_none: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>"
    /** @psalm-trace $_unpacked */
    // Laravel merges with array_merge(): a string key overwrites an earlier call's column.
    $_string_keys = $relation->withPivot(['key' => 'role'])->withPivot(['key' => 'rank']); // error: Trace "$_unpacked: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>"
    /** @psalm-trace $_string_keys */
    $_string_key_unpacked = $relation->withPivot(['key' => 'role'])->withPivot([...['key' => 'rank']]); // error: Trace "$_string_keys: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>"
    /** @psalm-trace $_string_key_unpacked */
    // An explicit int key can collide with an implicit one: PHP keeps only the later column.
    $_int_key = $relation->withPivot(['role', 0 => 'rank']); // error: Trace "$_string_key_unpacked: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>", DuplicateArrayKey "Key '0' already exists on array"
    /** @psalm-trace $_int_key */ // error: Trace "$_int_key: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot, 'pivot'>"
}

/** @param BelongsToMany<User, Team, Membership, 'pivot'> $relation */
function custom_pivot_refines(BelongsToMany $relation): void
{
    $_custom = $relation->withPivot('role');
    /** @psalm-trace $_custom */ // error: Trace "$_custom: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Membership&object{role:mixed}, 'pivot'>"
}

/** @param MorphToMany<User, Team, MorphPivot, 'pivot'> $relation */
function morph_keeps_class(MorphToMany $relation): void
{
    $_morph = $relation->withPivot('role');
    /** @psalm-trace $_morph */ // error: Trace "$_morph: Illuminate\Database\Eloquent\Relations\MorphToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\MorphPivot&object{role:mixed}, 'pivot'>"
}

/** @param BelongsToMany<User, Team, Pivot&object{role: string}, 'pivot'> $relation */
function reselect_keeps_known_types(BelongsToMany $relation): void
{
    // Laravel only appends columns, never retypes them: `role` stays string, `extra` is new.
    $_reselected = $relation->withPivot('role', 'extra');
    /** @psalm-trace $_reselected */ // error: Trace "$_reselected: Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\User, Tests\Psalm\LaravelPlugin\Sandbox\WithPivotShape\Team, Illuminate\Database\Eloquent\Relations\Pivot&object{role:string, extra:mixed}, 'pivot'>"
}
?>
