<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch;

use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * End to end for #1944: a pivot column read through the refined TPivotModel.
 */
class User extends Model {}

class Team extends Model
{
    // Without a migration the inferred `role` is `mixed`, so the declared `string` is a coercion.
    /** @return BelongsToMany<User, $this, Pivot&object{role: string}, 'pivot'> */ // error: MixedReturnTypeCoercion "The declared return type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\User, Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\Team&static, Illuminate\Database\Eloquent\Relations\Pivot&object{role:string}, 'pivot'>' for Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\Team::members is more specific than the inferred return type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\User, Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\Team&static, Illuminate\Database\Eloquent\Relations\Pivot&object{role:mixed, created_at:Illuminate\Support\Carbon|null, updated_at:Illuminate\Support\Carbon|null}, 'pivot'>'"
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps(); // error: MixedReturnTypeCoercion "The type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\User, Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\Team&static, Illuminate\Database\Eloquent\Relations\Pivot&object{role:mixed, created_at:Illuminate\Support\Carbon|null, updated_at:Illuminate\Support\Carbon|null}, 'pivot'>' is more general than the declared return type 'Illuminate\Database\Eloquent\Relations\BelongsToMany<Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\User, Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\Team&static, Illuminate\Database\Eloquent\Relations\Pivot&object{role:string}, 'pivot'>' for Tests\Psalm\LaravelPlugin\Sandbox\PivotPropertyFetch\Team::members"
    }
}

/** @param Pivot&object{role: string} $pivot */
function pivot_shape(Pivot $pivot): string
{
    $role = $pivot->role;
    /** @psalm-trace $role */

    return $role; // error: Trace "$role: string"
}

function declared_shape(Team $team): string
{
    $role = $team->members()->firstOrFail()->pivot->role;
    /** @psalm-trace $role */

    return $role; // error: Trace "$role: string"
}

function with_pivot_columns(WorkOrder $order): void
{
    // The harness has no migrations, so the withPivot() columns read `mixed`.
    $pivot = $order->parts()->firstOrFail()->pivot;
    /** @psalm-trace $pivot */
    $_quantity = $pivot->quantity; // error: Trace "$pivot: Illuminate\Database\Eloquent\Relations\Pivot&object{quantity:mixed, unit_price:mixed}"
    /** @psalm-trace $_quantity */ // error: Trace "$_quantity: mixed"
}
?>
