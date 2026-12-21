<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

trait HostedRelation
{
    public function traitCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsToMany<Customer, Book, Pivot&object{role:int}, 'pivot'> */
    public function rankedCustomers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)->withPivot('role');
    }
}
