<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait SharedRelations
{
    /** @return BelongsTo */
    public function sharedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function mixedFirst(): BelongsTo
    {
        return $this->firstTarget();
    }

    public function mixedSecond(): BelongsTo
    {
        return $this->secondTarget();
    }

    public function adaptedCustomer(): BelongsTo
    {
        return $this->firstTarget();
    }
}
