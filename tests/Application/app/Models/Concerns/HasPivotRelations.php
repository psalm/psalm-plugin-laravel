<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Artist;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Trait-hosted many-to-many relations (#2727). No other relation of this kind yields Artist or Vehicle.
 *
 * @psalm-require-extends \Illuminate\Database\Eloquent\Model
 */
trait HasPivotRelations
{
    /**
     * The body does not name the related model, the documented type does.
     *
     * @return BelongsToMany<Artist, $this>
     */
    public function artists(): BelongsToMany
    {
        $artist = Artist::class;

        return $this->belongsToMany($artist);
    }

    /** The pivot of these vehicles is `$loan`, they have no `$pivot`. */
    public function loanedVehicles(): BelongsToMany
    {
        return $this->belongsToMany(Vehicle::class)->as('loan');
    }

    /**
     * Says nothing about a single model, so none gets a `$pivot` from it.
     *
     * @param class-string<Model> $model
     * @return BelongsToMany<Model, $this>
     */
    public function anyModels(string $model): BelongsToMany
    {
        return $this->belongsToMany($model);
    }
}
