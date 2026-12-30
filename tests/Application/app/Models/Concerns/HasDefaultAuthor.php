<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HasDefaultAuthor
{
    /** @return BelongsTo<Customer, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault();
    }
}
