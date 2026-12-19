<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/** @template T */
trait HasTypedItems
{
    /** @return list<T> */
    public function getItemsAttribute(): array
    {
        return [];
    }
}
