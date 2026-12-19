<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/** Accessor returning `self`: relative to the class using the trait, not to a subclass that is queried. */
trait HasSelfOrigin
{
    public function getOriginAttribute(): self
    {
        return new self();
    }
}
