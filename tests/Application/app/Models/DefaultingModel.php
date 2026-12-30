<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasDefaultAuthor;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Relations with and without a `withDefault()` that sets a default. */
final class DefaultingModel extends AbstractDefaultingModel
{
    use HasDefaultAuthor;

    /** @return BelongsTo<Customer, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault();
    }

    public function arrayOwner(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault(['name' => 'Guest']);
    }

    public function closureOwner(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault(static fn(Customer $customer): Customer => $customer);
    }

    /** @return HasOne<Vehicle, $this> */
    public function preview(): HasOne
    {
        return $this->hasOne(Vehicle::class)->withDefault();
    }

    public function plainOwner(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function delegatedOwner(): BelongsTo
    {
        return $this->plainOwner()->withDefault();
    }

    public function falseOwner(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault(callback: false);
    }

    public function emptyOwner(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault([]);
    }

    public function variableOwner(bool $default = true): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault($default);
    }

    public function sometimesOwner(): BelongsTo
    {
        if ($this->exists) {
            return $this->belongsTo(Customer::class);
        }

        return $this->belongsTo(Customer::class)->withDefault();
    }

    public function disabledOwner(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withDefault()->withDefault(false);
    }

    /** @return BelongsTo<Customer, $this> */
    #[\Override]
    public function editor(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function commentable(): MorphTo
    {
        return $this->morphTo()->withDefault();
    }

    /** @return MorphTo<Customer|Vehicle, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withDefault();
    }
}
