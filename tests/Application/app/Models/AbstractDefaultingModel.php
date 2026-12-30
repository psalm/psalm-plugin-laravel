<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

abstract class AbstractDefaultingModel extends Model
{
    /** @return BelongsTo<Customer, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault();
    }

    /** @return BelongsTo<Customer, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault();
    }
}
