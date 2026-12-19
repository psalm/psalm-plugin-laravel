<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Declares a relation under a name a `Customer` resolver is registered under: a `Customer` may be this class. */
final class RelationOverridingCustomer extends Customer
{
    /** @return HasMany<WorkOrder, $this> */
    public function overriddenVehicles(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }
}
