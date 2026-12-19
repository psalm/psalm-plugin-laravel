<?php

declare(strict_types=1);

namespace App\Models;

use App\Collections\AggregateOverridingCollection;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A model whose registered custom collection overrides `loadAggregate()`, which the model's `load*()` aggregates
 * run through.
 */
#[CollectedBy(AggregateOverridingCollection::class)]
final class AggregateCollectionModel extends Model
{
    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}
