<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Factories\Concerns;

use Illuminate\Database\Eloquent\Model;

/** A trait overriding a listed factory method. */
trait MapsFactoryKeys
{
    /**
     * @param array<string, mixed> $attributes
     * @return mixed
     */
    public function make($attributes = [], ?Model $parent = null)
    {
        unset($attributes['headline']);

        return parent::make($attributes, $parent);
    }
}
