<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/** Accessor returning `parent`: relative to the class using the trait. */
trait HasParentAncestor
{
    public function getAncestorAttribute(): parent
    {
        return new parent();
    }
}
