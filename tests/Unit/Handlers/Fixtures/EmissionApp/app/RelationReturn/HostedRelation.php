<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HostedRelation
{
    public function traitCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
