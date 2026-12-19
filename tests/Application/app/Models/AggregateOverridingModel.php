<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A model that overrides `loadAggregate()`, which every `load*()` aggregate of the model delegates to, so the contract
 * of an aggregate constraint closure is its own, not Laravel's.
 */
final class AggregateOverridingModel extends Model
{
    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** @inheritDoc */
    #[\Override]
    public function loadAggregate($relations, $column, $function = null)
    {
        parent::loadAggregate($relations, $column, $function);

        return $this;
    }
}
