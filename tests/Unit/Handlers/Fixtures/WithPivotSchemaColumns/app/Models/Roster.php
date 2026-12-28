<?php

declare(strict_types=1);

namespace WithPivotFixture\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Declared pivot shapes checked against the columns known from the migrations. */
final class Roster extends Model
{
    /** @return BelongsToMany<User, $this, Pivot&object{role: string}, 'pivot'> */
    public function declaredRole(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships_stamped')->withPivot('role');
    }

    /** @return BelongsToMany<User, $this, Pivot&object{role: string}, 'pivot'> */
    public function declaredRoleWithTimestamps(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships_stamped')->withPivot('role')->withTimestamps();
    }

    /**
     * `rank` is an integer column.
     *
     * @return BelongsToMany<User, $this, Pivot&object{rank: string}, 'pivot'>
     */
    public function declaredRank(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_user')->withPivot('rank');
    }
}
