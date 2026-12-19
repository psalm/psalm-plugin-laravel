<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\SelectOverridingBuilder;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A model whose registered custom builder declares its own `select()`, which its `load*()` aggregates run through.
 */
#[UseEloquentBuilder(SelectOverridingBuilder::class)]
final class SelectOverridingModel extends Model
{
    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}
